/**
 * Odstránenie farby z videa (chroma key) priamo v shaderi.
 * Rovnaký kód používa prehrávač aj editor v adminovi, takže náhľad sedí s tým, čo uvidí divák.
 * Súbor zámerne neimportuje three.js – pracuje s ľubovoľným MeshBasicMaterial.
 */

export const CHROMA_DEFAULTS = { on: false, color: '#00b140', extra: [], tol: 18, soft: 10, spill: 50, alpha: 100 };
export const CHROMA_MAX_EXTRA = 3;

/** Ďalšia farba: { color, tol, soft, spill }. Staršie uloženia mali len hex – nastavenia zdedí od hlavnej farby. */
export function normExtra(c, base) {
	const b = { ...CHROMA_DEFAULTS, ...(base || {}) };
	const o = typeof c === 'string' ? { color: c } : { ...(c || {}) };
	return { color: o.color || '#ffffff', alpha: o.alpha ?? b.alpha, tol: o.tol ?? b.tol, soft: o.soft ?? b.soft, spill: o.spill ?? b.spill };
}

export function hexToRgb(hex) {
	const m = /^#?([0-9a-f]{6})$/i.exec(String(hex || '').trim());
	const n = m ? parseInt(m[1], 16) : 0x00b140;
	return [((n >> 16) & 255) / 255, ((n >> 8) & 255) / 255, (n & 255) / 255];
}

export function rgbToHex(r, g, b) {
	return '#' + [r, g, b].map((v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0')).join('');
}

const PARS = `
uniform vec3 arsKey;
uniform vec3 arsKeys[3];
uniform float arsCount;
uniform float arsOn;
uniform float arsTol;
uniform float arsSoft;
uniform float arsSpill;
uniform float arsAmt;
uniform float arsKAmt[3];
uniform float arsKTol[3];
uniform float arsKSoft[3];
uniform float arsKSpill[3];
vec3 arsToSRGB( vec3 c ) {
	return mix( pow( max( c, vec3( 0.0 ) ), vec3( 0.41666 ) ) * 1.055 - vec3( 0.055 ), c * 12.92, vec3( lessThanEqual( c, vec3( 0.0031308 ) ) ) );
}
vec3 arsYCC( vec3 c ) {
	return vec3(
		0.299 * c.r + 0.587 * c.g + 0.114 * c.b,
		-0.168736 * c.r - 0.331264 * c.g + 0.5 * c.b,
		0.5 * c.r - 0.418688 * c.g - 0.081312 * c.b
	);
}
`;

const MAIN = `
if ( arsOn > 0.5 ) {
	vec3 arsSrc = diffuseColor.rgb;
	#ifdef DECODE_VIDEO_TEXTURE
		arsSrc = arsToSRGB( arsSrc );
	#endif
	vec3 arsY = arsYCC( arsSrc );
	vec3 arsD = arsY - arsYCC( arsKey );
	arsD.x *= 0.5; // jas váži menej ako farba – tiene na pozadí sa odstránia tiež
	float arsDist = length( arsD );
	// Priehľadnosť farby: 100 % = farba úplne zmizne, menej = len presvitá.
	float arsAlpha = 1.0 - arsAmt * ( 1.0 - smoothstep( arsTol, arsTol + arsSoft + 0.0001, arsDist ) );
	// Potlačenie presvitania: okraje, ktoré nesú odtieň odstraňovanej farby, sa odfarbia.
	float arsSp = ( 1.0 - smoothstep( arsTol, arsTol + arsSoft + 0.15, arsDist ) ) * arsSpill;
	// Ďalšie farby, každá s vlastnou toleranciou, mäkkosťou a presvitom.
	for ( int i = 0; i < 3; i++ ) {
		if ( float( i ) < arsCount ) {
			vec3 arsE = arsY - arsYCC( arsKeys[ i ] );
			arsE.x *= 0.5;
			float arsDi = length( arsE );
			arsAlpha = min( arsAlpha, 1.0 - arsKAmt[ i ] * ( 1.0 - smoothstep( arsKTol[ i ], arsKTol[ i ] + arsKSoft[ i ] + 0.0001, arsDi ) ) );
			arsSp = max( arsSp, ( 1.0 - smoothstep( arsKTol[ i ], arsKTol[ i ] + arsKSoft[ i ] + 0.15, arsDi ) ) * arsKSpill[ i ] );
		}
	}
	float arsLum = dot( diffuseColor.rgb, vec3( 0.2126, 0.7152, 0.0722 ) );
	diffuseColor.rgb = mix( diffuseColor.rgb, vec3( arsLum ), arsSp );
	diffuseColor.a *= arsAlpha;
}
`;

/** Prevod hodnôt z administrácie (0–100) na uniformy shadera. */
function toUniformValues(opts) {
	const o = { ...CHROMA_DEFAULTS, ...(opts || {}) };
	const extra = (Array.isArray(o.extra) ? o.extra : []).slice(0, 3).map((c) => normExtra(c, o));
	const at = (i) => extra[i] || normExtra(o.color, o);
	const keys = [0, 1, 2].flatMap((i) => hexToRgb(at(i).color)); // ploché pole pre vec3[3]
	return {
		arsKey: hexToRgb(o.color),
		arsKeys: keys,
		arsCount: extra.length,
		arsOn: o.on ? 1 : 0,
		arsTol: (Number(o.tol) / 100) * 0.6,
		arsSoft: (Number(o.soft) / 100) * 0.3,
		arsSpill: Number(o.spill) / 100,
		arsAmt: Number(o.alpha ?? 100) / 100,
		arsKAmt: [0, 1, 2].map((i) => Number(at(i).alpha) / 100),
		arsKTol: [0, 1, 2].map((i) => (Number(at(i).tol) / 100) * 0.6),
		arsKSoft: [0, 1, 2].map((i) => (Number(at(i).soft) / 100) * 0.3),
		arsKSpill: [0, 1, 2].map((i) => Number(at(i).spill) / 100),
	};
}

/**
 * Pripojí chroma key k materiálu. Vráti funkciu, ktorou sa dajú nastavenia meniť
 * za behu bez prekompilovania shadera.
 */
export function applyChroma(material, opts) {
	const uniforms = {};
	const set = (next) => {
		const v = toUniformValues(next);
		Object.keys(v).forEach((k) => {
			if (!uniforms[k]) uniforms[k] = { value: v[k] };
			else uniforms[k].value = v[k];
		});
	};
	set(opts);
	material.onBeforeCompile = (shader) => {
		Object.assign(shader.uniforms, uniforms);
		shader.fragmentShader = shader.fragmentShader
			.replace('void main() {', PARS + '\nvoid main() {')
			.replace('#include <map_fragment>', '#include <map_fragment>\n' + MAIN);
	};
	material.customProgramCacheKey = () => 'ars-chroma';
	material.needsUpdate = true;
	return set;
}
