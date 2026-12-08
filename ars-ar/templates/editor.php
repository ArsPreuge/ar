<?php
/**
 * Editor scény v metaboxe. Premenné: $w (dielo), $target (obrázok diela alebo null).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ars_video = $w['video'];
$ars_sc    = $w['scene'];
$ars_ch    = $w['chroma'];
?>
<div class="ars-ed" data-editor
	data-target="<?php echo esc_url( $target ? $target['url'] : '' ); ?>"
	data-target-aspect="<?php echo esc_attr( $target && $target['width'] ? $target['height'] / $target['width'] : 1 ); ?>"
	data-video="<?php echo esc_url( $ars_video ); ?>">

	<input type="hidden" name="ars_scene" value="<?php echo esc_attr( wp_json_encode( $ars_sc ) ); ?>">
	<input type="hidden" name="ars_chroma" value="<?php echo esc_attr( wp_json_encode( $ars_ch ) ); ?>">

	<div class="ars-ed__bar">
		<div class="ars-ed__seg" role="group" aria-label="Pohľad">
			<button type="button" class="is-active" data-view="2d">2D</button>
			<button type="button" data-view="3d">3D</button>
			<button type="button" data-view="preview">Náhľad</button>
		</div>
		<div class="ars-ed__seg" role="group" aria-label="Nástroj" data-tools>
			<button type="button" class="is-active" data-tool="translate" title="Posunúť (W)">Posunúť</button>
			<button type="button" data-tool="rotate" title="Otočiť (E)">Otočiť</button>
			<button type="button" data-tool="scale" title="Zmeniť veľkosť (R)">Veľkosť</button>
		</div>
		<span class="ars-ed__spacer"></span>
		<button type="button" class="button" data-act="undo" title="Späť (Ctrl+Z)" disabled>↶ Späť</button>
		<button type="button" class="button" data-act="fit">Prispôsobiť dielu</button>
	</div>

	<div class="ars-ed__main">
		<div class="ars-ed__stage" data-stage>
			<div class="ars-ed__empty" data-empty>Najprv vyber fotku diela a video vyššie. Editor sa zobrazí hneď po výbere.</div>
			<div class="ars-ed__pickhint" data-pickhint hidden>Ťukni na farbu vo videu, ktorú chceš odstrániť</div>
			<div class="ars-ed__msg" data-msg hidden></div>
		</div>

		<aside class="ars-ed__panel">
			<details open>
				<summary>Umiestnenie</summary>
				<p class="ars-ed__hint">V % šírky diela. Z je vzdialenosť pred dielom (záporná = za dielom).</p>
				<div class="ars-ed__grid3">
					<label>X <input type="number" step="1" data-f="px"></label>
					<label>Y <input type="number" step="1" data-f="py"></label>
					<label>Z <input type="number" step="1" data-f="pz"></label>
				</div>
				<p class="ars-ed__label">Otočenie (°)</p>
				<div class="ars-ed__grid3">
					<label>X <input type="number" step="1" data-f="rx"></label>
					<label>Y <input type="number" step="1" data-f="ry"></label>
					<label>Z <input type="number" step="1" data-f="rz"></label>
				</div>
				<p class="ars-ed__label">Veľkosť (%)</p>
				<div class="ars-ed__grid3">
					<label>Š <input type="number" step="1" min="1" data-f="sx"></label>
					<label>V <input type="number" step="1" min="1" data-f="sy"></label>
					<label class="ars-ed__lock" title="Zachovať pomer strán"><input type="checkbox" data-lock checked> 🔗</label>
				</div>
				<label class="ars-ed__row">Pomer strán videa
					<select data-f="fit">
						<option value="target">podľa diela (roztiahne video)</option>
						<option value="video">podľa videa</option>
					</select>
				</label>
			</details>

			<details open>
				<summary>Odstrániť farbu z videa</summary>
				<label class="ars-ed__row"><input type="checkbox" data-c="on"> Zapnúť (napr. zelené pozadie, biela, čierna)</label>
				<div class="ars-ed__color">
					<input type="color" data-c="color" aria-label="Farba na odstránenie">
					<button type="button" class="button" data-act="pick">Vybrať z videa</button>
				</div>
				<label class="ars-ed__range">Tolerancia <output data-out="tol"></output>
					<input type="range" min="0" max="100" data-c="tol"></label>
				<label class="ars-ed__range">Mäkkosť okraja <output data-out="soft"></output>
					<input type="range" min="0" max="100" data-c="soft"></label>
				<label class="ars-ed__range">Potlačenie presvitania <output data-out="spill"></output>
					<input type="range" min="0" max="100" data-c="spill"></label>
				<label class="ars-ed__row"><input type="checkbox" data-checker> Šachovnica namiesto diela (lepšie vidno priehľadnosť)</label>
			</details>
		</aside>
	</div>

	<div class="ars-ed__time">
		<button type="button" class="button" data-act="play" aria-label="Prehrať / pozastaviť">❚❚</button>
		<input type="range" min="0" max="1000" value="0" data-seek aria-label="Čas videa">
		<span data-timecode>0:00</span>
	</div>
	<p class="description">Zmeny v editore sa uložia spolu s dielom (tlačidlo <strong>Aktualizovať</strong> v administrácii, <strong>Uložiť</strong> v štúdiu). Rozpoznávanie netreba aktualizovať. Myšou: ťahaj kruhy/šípky pri videu, v 3D otáčaj pohľad ťahaním mimo videa, koliesko približuje. Na iPade jedným prstom otáčaš, dvoma približuješ.</p>
</div>
