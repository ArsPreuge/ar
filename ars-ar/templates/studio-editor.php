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
		<span class="bx-dirty" data-dirty hidden>Nepublikované zmeny</span>
		<button type="submit" class="bx-save">Publikovať</button>
	</header>

	<div class="bx-body">
		<!-- Nastavenia vybranej vrstvy / diela -->
		<aside class="bx-side bx-settings">
			<div data-panel="work">
				<h3>Predloha</h3>
				<?php /* Náhľady ako pozadie: pluginy na lazy-load (napr. LiteSpeed) prepisujú <img> a ostane prázdny. */ ?>
				<button type="button" class="bx-trigger" data-act="pick-target" title="Vybrať predlohu" data-trigger-preview<?php if ( $ars_target ) : ?> style="background-image:url('<?php echo esc_url( $ars_target['url'] ); ?>')"<?php endif; ?>>
					<?php if ( ! $ars_target ) : ?><span class="bx-trigger__empty"><i data-ic="image"></i>Vybrať predlohu</span><?php endif; ?>
					<span class="bx-trigger__edit"><i data-ic="image"></i> Zmeniť</span>
				</button>
				<p class="bx-hint">Fotka, podľa ktorej kamera dielo rozpozná.</p>
				<div class="bx-warn" data-similar hidden></div>
				<div class="bx-rows">
					<label class="bx-row"><i data-ic="folder"></i><span>Priečinok</span><select name="ars_folder">
						<option value="0">Žiadny</option>
						<?php foreach ( ars_ar_folders() as $ars_f ) : ?>
							<option value="<?php echo (int) $ars_f->term_id; ?>" <?php selected( $ars_folder, $ars_f->term_id ); ?>><?php echo esc_html( $ars_f->name ); ?></option>
						<?php endforeach; ?>
					</select></label>
					<?php if ( current_user_can( 'edit_others_posts' ) ) : ?>
						<?php $ars_owner = $post->ID ? (int) get_post_field( 'post_author', $post->ID ) : get_current_user_id(); ?>
						<label class="bx-row"><i data-ic="user"></i><span>Autor</span><select name="ars_author">
							<?php foreach ( ars_ar_studio_authors() as $ars_u ) : ?>
								<option value="<?php echo (int) $ars_u->ID; ?>" <?php selected( $ars_owner, (int) $ars_u->ID ); ?>><?php echo esc_html( $ars_u->display_name ); ?></option>
							<?php endforeach; ?>
						</select></label>
					<?php endif; ?>
					<label class="bx-row bx-row--switch"><i data-ic="grid"></i><span>Šachovnica</span><input type="checkbox" data-checker class="bx-switch" title="Zobraziť šachovnicu namiesto fotky – lepšie vidno priehľadnosť"></label>
				</div>
				<details class="bx-linkbox"<?php echo $ars_w['link'] ? ' open' : ''; ?>>
					<summary>Odkaz pod videom</summary>
					<div class="bx-field2"><i data-ic="link"></i><input type="url" name="ars_link" value="<?php echo esc_attr( $ars_w['link'] ); ?>" placeholder="https://adresa-o-diele.sk"></div>
					<div class="bx-field2"><span class="bx-field2__t">T</span><input type="text" name="ars_link_text" value="<?php echo esc_attr( $ars_w['link_text'] ); ?>" placeholder="Viac o diele"></div>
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
				<?php if ( $post->ID ) : ?>
					<p class="bx-delwork"><a class="bx-danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ars_ar_studio_delete&dielo=' . $post->ID ), 'ars_ar_studio_delete_' . $post->ID ) ); ?>" onclick="return confirm('Presunúť dielo do koša?')"><i data-ic="trash"></i> Zmazať dielo</a></p>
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

				<details open>
					<summary>Umiestnenie</summary>
					<div class="bx-sl"><span>X</span><input type="range" min="-100" max="100" step="0.5" data-f="px"><input type="number" step="any" data-f="px"><i>%</i></div>
					<div class="bx-sl"><span>Y</span><input type="range" min="-100" max="100" step="0.5" data-f="py"><input type="number" step="any" data-f="py"><i>%</i></div>
					<div class="bx-sl"><span>Z</span><input type="range" min="-100" max="100" step="0.5" data-f="pz"><input type="number" step="any" data-f="pz"><i>%</i></div>
					<div class="bx-sl"><span>Otočenie</span><input type="range" min="-180" max="180" step="1" data-f="rz"><input type="number" step="any" data-f="rz"><i>°</i></div>
					<div class="bx-sl"><span>Sklon X</span><input type="range" min="-90" max="90" step="1" data-f="rx"><input type="number" step="any" data-f="rx"><i>°</i></div>
					<div class="bx-sl"><span>Sklon Y</span><input type="range" min="-90" max="90" step="1" data-f="ry"><input type="number" step="any" data-f="ry"><i>°</i></div>
					<div class="bx-lockgrp">
						<div>
							<div class="bx-sl"><span>Šírka</span><input type="range" min="1" max="300" step="1" data-f="sx"><input type="number" step="any" min="1" data-f="sx"></div>
							<div class="bx-sl"><span>Výška</span><input type="range" min="1" max="300" step="1" data-f="sy"><input type="number" step="any" min="1" data-f="sy"></div>
						</div>
						<label class="bx-link" title="Zachovať pomer strán"><input type="checkbox" data-lock checked hidden><span class="is-on"><i data-ic="link"></i></span><span class="is-off"><i data-ic="link-off"></i></span></label>
					</div>
				</details>

				<details>
					<summary>Priehľadnosť</summary>
					<div data-keys></div>
					<p class="bx-hint" data-pickhint hidden>Ťukni do vrstvy na farbu, ktorú chceš odstrániť.</p>
					<button type="button" class="bx-btn bx-btn--ghost bx-btn--small" data-act="add-color">+ Pridať ďalšiu farbu</button>
				</details>

				<details>
					<summary>Orez</summary>
					<div class="bx-sl"><span>Vľavo</span><input type="range" min="0" max="95" step="0.5" data-crop="0"><input type="number" step="any" min="0" max="95" data-crop="0"><i>%</i></div>
					<div class="bx-sl"><span>Vpravo</span><input type="range" min="0" max="95" step="0.5" data-crop="2"><input type="number" step="any" min="0" max="95" data-crop="2"><i>%</i></div>
					<div class="bx-sl"><span>Hore</span><input type="range" min="0" max="95" step="0.5" data-crop="1"><input type="number" step="any" min="0" max="95" data-crop="1"><i>%</i></div>
					<div class="bx-sl"><span>Dole</span><input type="range" min="0" max="95" step="0.5" data-crop="3"><input type="number" step="any" min="0" max="95" data-crop="3"><i>%</i></div>
					<div class="bx-row2 bx-row2--btns">
						<button type="button" class="bx-btn bx-btn--ghost bx-btn--small" data-act="fit" title="Roztiahne vrstvu na celé dielo a oreže, čo prečnieva">Na celé dielo</button>
						<button type="button" class="bx-btn bx-btn--ghost bx-btn--small" data-act="reset-crop">Zrušiť orez</button>
					</div>
					<select data-f="fit" hidden><option value="target">target</option><option value="media">media</option></select>
				</details>

				<details>
					<summary>Prehrávanie</summary>
					<label class="bx-check" data-only="video"><input type="checkbox" data-l="sound"> Zvuk</label>
					<div class="bx-sl" data-only="video" data-vol><span>Hlasitosť</span><input type="range" min="0" max="100" step="1" data-l="volume"><input type="number" step="1" min="0" max="100" data-l="volume"><i>%</i></div>
					<label class="bx-check" data-only="video"><input type="checkbox" data-l="loop"> Dokola</label>
					<label class="bx-check"><input type="checkbox" data-l="fade"> Plynulý nábeh</label>
					<div class="bx-sl"><span>Začiatok</span><input type="range" min="0" max="30" step="0.5" data-l="start"><input type="number" step="any" min="0" data-l="start"><i>s</i></div>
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
				<button type="button" class="bx-btn bx-btn--add" data-act="add-layer">+ Pridať vrstvu</button>
			</div>
		</aside>
	</div>
</form>
