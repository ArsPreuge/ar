<?php
/**
 * Editor diela v štúdiu (ako Artivive Bridge): vrstvy vpravo, nastavenia vľavo, plátno v strede, časová os dole.
 * Premenné: $post (WP_Post alebo objekt s ID 0 pre nové dielo).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ars_w      = ars_ar_get_work( $post->ID );
$ars_target = $ars_w['target_id'] ? ars_ar_target_image( $ars_w['target_id'] ) : null;
$ars_layers = $post->ID ? ars_ar_get_layers( $post->ID ) : array();
$ars_tag    = ars_ar_get_tag( $post->ID );
// Fotky ostatných diel – editor upozorní, ak je nová fotka príliš podobná (engine by si ich mohol zameniť).
$ars_others = array();
foreach ( get_posts( array( 'post_type' => ARS_AR_CPT, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'exclude' => $post->ID ? array( $post->ID ) : array() ) ) as $ars_oid ) {
	$ars_otid = (int) get_post_meta( $ars_oid, '_ars_target_id', true );
	$ars_ourl = $ars_otid ? wp_get_attachment_image_url( $ars_otid, 'medium' ) : '';
	if ( $ars_ourl ) {
		$ars_others[] = array( 'id' => $ars_oid, 'title' => get_the_title( $ars_oid ), 'url' => $ars_ourl, 'edit' => ars_ar_studio_url( array( 'dielo' => $ars_oid ) ) );
	}
}
?>
<form class="bx" novalidate method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-bx
	data-target="<?php echo esc_url( $ars_target ? $ars_target['url'] : '' ); ?>"
	data-others="<?php echo esc_attr( wp_json_encode( $ars_others ) ); ?>"
	data-target-aspect="<?php echo esc_attr( $ars_target && $ars_target['width'] ? $ars_target['height'] / $ars_target['width'] : 0.75 ); ?>">
	<?php wp_nonce_field( 'ars_ar_save_work', 'ars_ar_nonce' ); ?>
	<input type="hidden" name="action" value="ars_ar_studio_save">
	<input type="hidden" name="post_ID" value="<?php echo esc_attr( $post->ID ); ?>">
	<input type="hidden" name="ars_layers" value="<?php echo esc_attr( wp_json_encode( $ars_layers ) ); ?>">
	<input type="hidden" name="ars_target_id" value="<?php echo esc_attr( $ars_w['target_id'] ); ?>">

	<header class="bx-top">
		<?php
		$ars_folder = $post->ID ? ars_ar_work_folder( $post->ID ) : absint( $_GET['priecinok'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<a class="bx-back" href="<?php echo esc_url( ars_ar_studio_url( $ars_folder ? array( 'priecinok' => $ars_folder ) : array() ) ); ?>" title="Späť na diela"><i data-ic="back"></i></a>
		<input type="text" name="post_title" class="bx-title" value="<?php echo esc_attr( $post->post_title ); ?>" placeholder="Názov diela" required>
		<input type="hidden" name="ars_active" value="1"><?php // Dielo zo štúdia je vždy aktívne (prepínač Naživo Tomáš nechcel). ?>
		<span class="bx-dirty" data-dirty hidden>Neuložené zmeny</span>
		<button type="submit" class="bx-save">Uložiť</button>
	</header>

	<div class="bx-body">
		<!-- Nastavenia vybranej vrstvy / diela -->
		<aside class="bx-side bx-settings">
			<div data-panel="work">
				<h3>Predloha</h3>
				<?php /* Náhľady ako pozadie: pluginy na lazy-load (napr. LiteSpeed) prepisujú <img> a ostane prázdny. */ ?>
				<div class="bx-trigger" data-trigger-preview<?php if ( $ars_target ) : ?> style="background-image:url('<?php echo esc_url( $ars_target['url'] ); ?>')"<?php endif; ?>><?php if ( ! $ars_target ) : ?><span>Zatiaľ bez fotky diela</span><?php endif; ?></div>
				<button type="button" class="bx-btn" data-act="pick-target">Vybrať predlohu</button>
				<p class="bx-hint">Fotka, podľa ktorej kamera dielo rozpozná. Odfoť ho rovno spredu, bez okolia a odleskov.</p>
				<div class="bx-warn" data-similar hidden></div>
				<label class="bx-field">Priečinok<select name="ars_folder">
					<option value="0">Bez priečinka</option>
					<?php foreach ( ars_ar_folders() as $ars_f ) : ?>
						<option value="<?php echo (int) $ars_f->term_id; ?>" <?php selected( $ars_folder, $ars_f->term_id ); ?>><?php echo esc_html( $ars_f->name ); ?></option>
					<?php endforeach; ?>
				</select></label>
				<details open>
					<summary>Odkaz pod videom</summary>
					<label>Adresa „viac o diele“<input type="url" name="ars_link" value="<?php echo esc_attr( $ars_w['link'] ); ?>" placeholder="https://"></label>
					<label>Text tlačidla<input type="text" name="ars_link_text" value="<?php echo esc_attr( $ars_w['link_text'] ); ?>" placeholder="Viac o diele"></label>
				</details>
				<?php if ( 'apriltag' === ars_ar_setting( 'engine' ) ) : ?>
				<details>
					<summary>Značka AprilTag</summary>
					<label>Skutočná šírka diela (cm)<input type="number" name="ars_width_cm" min="1" step="any" value="<?php echo $ars_tag['width'] ? esc_attr( $ars_tag['width'] ) : ''; ?>"></label>
					<label>Veľkosť značky (cm)<input type="number" name="ars_tag_size" min="3" step="any" value="<?php echo esc_attr( $ars_tag['size'] ); ?>"></label>
					<label>Umiestnenie<select name="ars_tag_place"><?php foreach ( ars_ar_tag_places() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $ars_tag['place'], $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
					<?php if ( null !== $ars_tag['id'] && $post->ID ) : ?>
						<p class="bx-hint">Značka č. <?php echo esc_html( $ars_tag['id'] ); ?> · <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ars_ar_tag&post=' . $post->ID ), 'ars_ar_tag' ) ); ?>" target="_blank">na tlač</a></p>
					<?php endif; ?>
				</details>
				<?php endif; ?>
				<label class="bx-check"><input type="checkbox" data-checker> Šachovnica namiesto fotky (lepšie vidno priehľadnosť)</label>
				<?php if ( $post->ID ) : ?>
					<p><a class="bx-danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ars_ar_studio_delete&dielo=' . $post->ID ), 'ars_ar_studio_delete_' . $post->ID ) ); ?>" onclick="return confirm('Presunúť dielo do koša?')">Zmazať dielo</a></p>
				<?php endif; ?>
			</div>

			<div data-panel="layer" hidden>
				<div class="bx-layerhead">
					<input type="text" data-l="name" class="bx-lname" placeholder="Názov vrstvy">
					<div class="bx-icons">
						<button type="button" data-act="duplicate" title="Duplikovať"><i data-ic="copy"></i></button>
						<button type="button" data-act="toggle-visible" title="Zobraziť / skryť"><i data-ic="eye"></i></button>
						<button type="button" data-act="toggle-lock" title="Zamknúť"><i data-ic="unlock"></i></button>
						<button type="button" data-act="delete" title="Zmazať vrstvu"><i data-ic="trash"></i></button>
					</div>
				</div>
				<button type="button" class="bx-btn bx-btn--ghost" data-act="replace">Vymeniť súbor</button>

				<details open>
					<summary>Umiestnenie</summary>
					<div class="bx-sl"><span>X</span><input type="range" min="-100" max="100" step="0.5" data-f="px"><input type="number" step="any" data-f="px"><i>%</i></div>
					<div class="bx-sl"><span>Y</span><input type="range" min="-100" max="100" step="0.5" data-f="py"><input type="number" step="any" data-f="py"><i>%</i></div>
					<div class="bx-sl"><span>Z</span><input type="range" min="-100" max="100" step="0.5" data-f="pz"><input type="number" step="any" data-f="pz"><i>%</i></div>
					<div class="bx-sl"><span>Otočenie</span><input type="range" min="-180" max="180" step="1" data-f="rz"><input type="number" step="any" data-f="rz"><i>°</i></div>
					<div class="bx-sl"><span>Sklon X</span><input type="range" min="-90" max="90" step="1" data-f="rx"><input type="number" step="any" data-f="rx"><i>°</i></div>
					<div class="bx-sl"><span>Sklon Y</span><input type="range" min="-90" max="90" step="1" data-f="ry"><input type="number" step="any" data-f="ry"><i>°</i></div>
					<div class="bx-sl"><span>Šírka</span><input type="range" min="1" max="300" step="1" data-f="sx"><input type="number" step="any" min="1" data-f="sx"><i>%</i></div>
					<div class="bx-sl"><span>Výška</span><input type="range" min="1" max="300" step="1" data-f="sy"><input type="number" step="any" min="1" data-f="sy"><i>%</i></div>
					<label class="bx-check bx-lock"><input type="checkbox" data-lock checked> Zachovať pomer strán</label>
				</details>

				<details open>
					<summary>Priehľadnosť</summary>
					<div class="bx-key" data-main-key>
						<div class="bx-colorrow"><input type="color" data-c="color"><button type="button" class="bx-btn bx-btn--ghost bx-btn--icon" data-act="pick-color" data-slot="0" title="Kvapkadlo"><i data-ic="pipette"></i></button><button type="button" class="bx-btn bx-btn--ghost bx-btn--icon bx-key-del" data-act="toggle-chroma" title="Odstrániť farbu – zapnúť / vypnúť" data-chroma-eye></button><button type="button" class="bx-btn bx-btn--ghost bx-btn--icon" data-act="remove-color" data-slot="0" title="Zmazať farbu"><i data-ic="trash"></i></button></div>
						<label>Priehľadnosť <output data-out="alpha"></output><input type="range" min="0" max="100" data-c="alpha"></label>
						<label>Tolerancia <output data-out="tol"></output><input type="range" min="0" max="100" data-c="tol"></label>
						<label>Mäkkosť okraja <output data-out="soft"></output><input type="range" min="0" max="100" data-c="soft"></label>
						<label>Potlačiť presvit farby <output data-out="spill"></output><input type="range" min="0" max="100" data-c="spill"></label>
					</div>
					<div data-extra></div>
					<p class="bx-hint" data-pickhint hidden>Ťukni do vrstvy na farbu, ktorú chceš odstrániť.</p>
					<button type="button" class="bx-btn bx-btn--ghost bx-btn--small" data-act="add-color">+ Pridať ďalšiu farbu</button>
				</details>

				<details open>
					<summary>Úpravy</summary>
					<button type="button" class="bx-btn" data-act="fit">Prispôsobiť a orezať na dielo</button>
					<label>Pomer strán<select data-f="fit"><option value="target">podľa diela (roztiahnuť)</option><option value="media">podľa súboru</option></select></label>
					<div class="bx-row2"><label>Orez vľavo %<input type="number" min="0" max="95" step="any" data-crop="0"></label><label>vpravo %<input type="number" min="0" max="95" step="any" data-crop="2"></label></div>
					<div class="bx-row2"><label>Orez hore %<input type="number" min="0" max="95" step="any" data-crop="1"></label><label>dole %<input type="number" min="0" max="95" step="any" data-crop="3"></label></div>
					<button type="button" class="bx-btn bx-btn--ghost" data-act="reset-crop">Zrušiť orez</button>
				</details>

				<details open>
					<summary>Prehrávanie</summary>
					<label class="bx-check" data-only="video"><input type="checkbox" data-l="sound"> Zvuk z tejto vrstvy</label>
					<label class="bx-check" data-only="video"><input type="checkbox" data-l="loop"> Prehrávať dokola</label>
					<label class="bx-check"><input type="checkbox" data-l="fade"> Plynulý nábeh (fade in)</label>
					<label>Začiatok po rozpoznaní (s)<input type="number" min="0" step="any" data-l="start"></label>
				</details>
			</div>
		</aside>

		<!-- Plátno -->
		<section class="bx-center">
			<div class="bx-stage" data-stage>
				<div class="bx-empty" data-empty>Vyber fotku diela vľavo a pridaj vrstvu vpravo.</div>
				<div class="bx-msg" data-msg hidden></div>
				<div class="bx-floatbar" data-floatbar hidden>
					<button type="button" data-tool="translate" class="is-active" title="Posunúť (W)"><i data-ic="move"></i></button>
					<button type="button" data-tool="rotate" title="Otočiť (E)"><i data-ic="rotate"></i></button>
					<button type="button" data-tool="scale" title="Veľkosť (R)"><i data-ic="scale"></i></button>
					<button type="button" data-act="crop-mode" title="Orezať (C) – ťahaj okraje"><i data-ic="crop"></i></button>
					<span></span>
					<button type="button" data-act="undo" title="Späť (Ctrl+Z)" disabled><i data-ic="undo"></i></button>
				</div>
				<div class="bx-seg" role="group" aria-label="Pohľad">
					<button type="button" class="is-active" data-view="2d">2D</button>
					<button type="button" data-view="3d">3D</button>
					<button type="button" data-view="preview">Náhľad</button>
				</div>
			</div>
			<div class="bx-timeline">
				<button type="button" data-act="play" title="Prehrať"><i data-ic="play"></i></button>
				<button type="button" data-act="stop" title="Zastaviť"><i data-ic="stop"></i></button>
				<span class="bx-time" data-time>00:00.0</span>
				<input type="range" min="0" max="1000" value="0" data-scrub>
				<span class="bx-dur">Trvanie: <strong data-duration>0</strong> s</span>
			</div>
		</section>

		<!-- Vrstvy -->
		<aside class="bx-side bx-layers">
			<h3>Vrstvy</h3>
			<button type="button" class="bx-item bx-item--work" data-act="select-work" title="Predloha – fotka, podľa ktorej kamera dielo rozpozná"><span class="bx-item__thumb" data-chip-img<?php if ( $ars_target ) : ?> style="background-image:url('<?php echo esc_url( $ars_target['url'] ); ?>')"<?php endif; ?>></span><span class="bx-item__name">Predloha</span></button>
			<ol class="bx-list" data-list></ol>
			<div class="bx-add">
				<button type="button" class="bx-btn" data-act="add-video">+ Video</button>
				<button type="button" class="bx-btn" data-act="add-image">+ Obrázok</button>
			</div>
			<p class="bx-hint">Hore v zozname = vpredu. Poradie meníš šípkami. Video so zvukom je označené reproduktorom.</p>
		</aside>
	</div>
</form>
