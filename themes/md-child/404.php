<?php
/**
 * Custom architectural 404 template for Metal Divider (9 languages).
 *
 * Replaces Picostrap's default cartoon 404 with an obsidian-and-gold
 * architectural directory face. Notice picostrap5's header.php already opens
 * `<main id="theme-main">` and footer.php closes `</main>`, so this template
 * renders a `<section>` directly inside the single document `<main>`.
 *
 * @package md-child
 */

defined( 'ABSPATH' ) || exit;

( static function (): void {
	$lang = class_exists( '\MetalDivider\Site\I18n\Languages' )
		? \MetalDivider\Site\I18n\Languages::current()
		: 'en';

	$url = static function ( string $path ) use ( $lang ): string {
		if ( class_exists( '\MetalDivider\Site\I18n\Languages' ) ) {
			return \MetalDivider\Site\I18n\Languages::home_url( $path, $lang );
		}
		return home_url( $path );
	};

	$copy = array(
		'en'    => array(
			'eyebrow'       => '404 · PAGE NOT FOUND',
			'title'         => 'This architectural reference has moved or does not exist.',
			'lede'          => 'The link you followed may be outdated or mistyped. Explore our 146 laser-cut, perforated, and expanded stainless steel (304 / 316) screen patterns, review completed hospitality installations, or send your drawings directly to our engineering team.',
			'cta_home'      => 'Return to Home',
			'cta_home_sub'  => 'Overview, applications & fabrication capabilities',
			'cta_patterns'  => 'Browse 146 Patterns',
			'cta_pat_sub'   => 'Filter stainless steel 304 / 316 patterns by series',
			'cta_gallery'   => 'View Project Gallery',
			'cta_gal_sub'   => 'Installed hotel, facade & commercial partitions',
			'cta_quote'     => 'Request a Project Quote',
			'cta_quote_sub' => 'Upload CAD / PDF specs for an itemized quotation',
		),
		'zh'    => array(
			'eyebrow'       => '404 · 页面未找到',
			'title'         => '您访问的建筑屏风页面已迁移或不存在。',
			'lede'          => '您所访问的链接可能已过期或输入有误。欢迎浏览我们146款激光切割、冲孔及不锈钢拉伸网板（钢板网）屏风图案（304 / 316），查看已完工的酒店餐饮项目安装案例，或直接将您的图纸发送给我们的工程团队。',
			'cta_home'      => '返回当前语言首页',
			'cta_home_sub'  => '了解定制工艺、应用场景与工厂制造体系',
			'cta_patterns'  => '浏览 146 款图案库',
			'cta_pat_sub'   => '按系列筛选 304 / 316 不锈钢建筑屏风图案',
			'cta_gallery'   => '查看工程案例画廊',
			'cta_gal_sub'   => '酒店大堂、建筑立面与商业隔断实景案例',
			'cta_quote'     => '直接索取方案报价',
			'cta_quote_sub' => '提交尺寸或图纸，获取工程深化与报价反馈',
		),
		'es'    => array(
			'eyebrow'       => '404 · PÁGINA NO ENCONTRADA',
			'title'         => 'Esta referencia arquitectónica se ha movido o no existe.',
			'lede'          => 'El enlace que ha seguido puede estar desactualizado o mal escrito. Explore nuestros 146 patrones de celosías de acero inoxidable (304 / 316) cortadas por láser, perforadas y de metal expandido, revise instalaciones hoteleras completadas o envíe sus planos directamente a nuestro equipo de ingeniería.',
			'cta_home'      => 'Volver al inicio',
			'cta_home_sub'  => 'Resumen general, aplicaciones y fabricación',
			'cta_patterns'  => 'Explorar 146 patrones',
			'cta_pat_sub'   => 'Catálogo completo en acero inoxidable 304 / 316',
			'cta_gallery'   => 'Ver galería de proyectos',
			'cta_gal_sub'   => 'Instalaciones reales en hoteles, fachadas e interiores',
			'cta_quote'     => 'Solicitar cotización',
			'cta_quote_sub' => 'Envíe medidas o planos CAD / PDF a ingeniería',
		),
		'pt-br' => array(
			'eyebrow'       => '404 · PÁGINA NÃO ENCONTRADA',
			'title'         => 'Esta referência arquitetônica foi movida ou não existe.',
			'lede'          => 'O link que você seguiu pode estar desatualizado ou ter sido digitado incorretamente. Explore nossos 146 padrões de divisórias metálicas em aço inox (304 / 316) cortadas a laser, perfuradas e de chapa expandida, analise instalações concluídas no setor de hospitalidade ou envie seus desenhos diretamente para nossa equipe de engenharia.',
			'cta_home'      => 'Voltar para a página inicial',
			'cta_home_sub'  => 'Visão geral, aplicações e processos de fabricação',
			'cta_patterns'  => 'Explorar 146 padrões',
			'cta_pat_sub'   => 'Biblioteca completa em aço inoxidável 304 / 316',
			'cta_gallery'   => 'Ver galeria de projetos',
			'cta_gal_sub'   => 'Obras instaladas em hotéis, fachadas e ambientes comerciais',
			'cta_quote'     => 'Solicitar orçamento',
			'cta_quote_sub' => 'Envie dimensões ou arquivos CAD / PDF para análise',
		),
		'de'    => array(
			'eyebrow'       => '404 · SEITE NICHT GEFUNDEN',
			'title'         => 'Diese Architektur-Referenz wurde verschoben oder existiert nicht.',
			'lede'          => 'Der von Ihnen aufgerufene Link ist möglicherweise veraltet oder falsch eingegeben. Entdecken Sie unsere 146 lasergeschnittenen, gelochten und aus Edelstahl-Streckmetall (304 / 316) gefertigten Sichtschutzmuster, sehen Sie sich abgeschlossene Hotel- und Gastronomieprojekte an oder senden Sie Ihre Zeichnungen direkt an unser Engineering-Team.',
			'cta_home'      => 'Zurück zur Startseite',
			'cta_home_sub'  => 'Überblick, Einsatzbereiche und Fertigungstechnik',
			'cta_patterns'  => '146 Muster durchsuchen',
			'cta_pat_sub'   => 'Alle Serien aus Edelstahl 304 / 316 im Überblick',
			'cta_gallery'   => 'Projektgalerie ansehen',
			'cta_gal_sub'   => 'Realisierte Hotel-, Fassaden- und Innenraumprojekte',
			'cta_quote'     => 'Projektangebot anfordern',
			'cta_quote_sub' => 'Maße oder CAD-/PDF-Pläne zur Prüfung einreichen',
		),
		'fr'    => array(
			'eyebrow'       => '404 · PAGE INTROUVABLE',
			'title'         => 'Cette référence architecturale a été déplacée ou n’existe pas.',
			'lede'          => 'Le lien que vous avez suivi est peut-être obsolète ou mal saisi. Découvrez nos 146 motifs de claustras inox (304 / 316) découpe laser, perforés et en métal déployé, consultez nos réalisations pour l\'hôtellerie-restauration, ou envoyez directement vos plans à notre équipe d\'ingénierie.',
			'cta_home'      => 'Retour à l’accueil',
			'cta_home_sub'  => 'Présentation, applications et procédés d’usinage',
			'cta_patterns'  => 'Parcourir les 146 motifs',
			'cta_pat_sub'   => 'Catalogue complet en acier inoxydable 304 / 316',
			'cta_gallery'   => 'Voir la galerie de projets',
			'cta_gal_sub'   => 'Réalisations installées en hôtellerie et façades',
			'cta_quote'     => 'Demander un devis projet',
			'cta_quote_sub' => 'Transmettez vos cotes ou plans CAO / PDF',
		),
		'ar'    => array(
			'eyebrow'       => '404 · الصفحة غير موجودة',
			'title'         => 'هذا المرجع المعماري قد تم نقله أو أنه غير موجود.',
			'lede'          => 'قد يكون الرابط الذي اتبعته قديمًا أو مكتوبًا بشكل خاطئ. استكشف أنماط مشربية وفواصل ستانلس ستيل (304 / 316) المقطوعة بالليزر والمثقبة والمصنوعة من ألواح المعدن الممدد، وعددها 146 نمطًا، أو راجع تركيبات الضيافة المكتملة، أو أرسل رسوماتك مباشرة إلى فريقنا الهندسي.',
			'cta_home'      => 'العودة إلى الصفحة الرئيسية',
			'cta_home_sub'  => 'نظرة عامة على التطبيقات وقدرات التصنيع المعماري',
			'cta_patterns'  => 'تصفح 146 نمطاً معمارياً',
			'cta_pat_sub'   => 'استعراض أنماط الفولاذ المقاوم للصدأ 304 / 316 حسب السلسلة',
			'cta_gallery'   => 'مشاهدة معرض المشاريع',
			'cta_gal_sub'   => 'مشاريع منفذة للفنادق والواجهات والفواصل الداخلية',
			'cta_quote'     => 'طلب عرض سعر للمشروع',
			'cta_quote_sub' => 'أرسل الأبعاد أو ملفات CAD / PDF للمراجعة الهندسية',
		),
		'id'    => array(
			'eyebrow'       => '404 · HALAMAN TIDAK DITEMUKAN',
			'title'         => 'Referensi arsitektur ini telah dipindahkan atau tidak tersedia.',
			'lede'          => 'Tautan yang Anda ikuti mungkin sudah usang atau salah ketik. Jelajahi 146 pola partisi stainless steel (304 / 316) laser cutting, perforated, dan expanded metal kami, tinjau instalasi perhotelan yang telah selesai, atau kirimkan gambar Anda langsung ke tim engineering kami.',
			'cta_home'      => 'Kembali ke Beranda',
			'cta_home_sub'  => 'Ringkasan aplikasi, spesifikasi & fabrikasi pabrik',
			'cta_patterns'  => 'Jelajahi 146 Motif',
			'cta_pat_sub'   => 'Katalog lengkap panel baja tahan karat 304 / 316',
			'cta_gallery'   => 'Lihat Galeri Proyek',
			'cta_gal_sub'   => 'Instalasi hotel, fasad & ruang komersial',
			'cta_quote'     => 'Minta Penawaran Proyek',
			'cta_quote_sub' => 'Unggah ukuran atau gambar CAD / PDF untuk estimasi',
		),
		'vi'    => array(
			'eyebrow'       => '404 · KHÔNG TÌM THẤY TRANG',
			'title'         => 'Trang tham chiếu kiến trúc này đã được chuyển đi hoặc không tồn tại.',
			'lede'          => 'Liên kết bạn đã theo dõi có thể đã lỗi thời hoặc bị nhập sai. Hãy khám phá 146 hoa văn vách ngăn inox (304 / 316) cắt laser, đột lỗ và kéo giãn của chúng tôi, xem lại các công trình khách sạn đã hoàn thiện, hoặc gửi bản vẽ trực tiếp đến đội ngũ kỹ thuật của chúng tôi.',
			'cta_home'      => 'Quay về Trang chủ',
			'cta_home_sub'  => 'Tổng quan ứng dụng, quy cách & năng lực gia công',
			'cta_patterns'  => 'Xem 146 Mẫu Hoa Văn',
			'cta_pat_sub'   => 'Tra cứu toàn bộ dòng hoa văn thép không gỉ 304 / 316',
			'cta_gallery'   => 'Xem Thư Viện Dự Án',
			'cta_gal_sub'   => 'Công trình khách sạn, mặt dựng & nội thất thương mại',
			'cta_quote'     => 'Yêu Cầu Báo Giá Dự Án',
			'cta_quote_sub' => 'Gửi kích thước hoặc bản vẽ CAD / PDF cho đội kỹ thuật',
		),
	);

	$strings = $copy[ $lang ] ?? $copy['en'];

	get_header();
	?>
	<section class="md-404 md-error-route" aria-labelledby="md-404-title">
		<figure class="md-404__detail" aria-hidden="true">
			<img src="/wp-content/uploads/2026/12/scene-08-hidden-channel-detail-768w.webp" srcset="/wp-content/uploads/2026/12/scene-08-hidden-channel-detail-480w.webp 480w, /wp-content/uploads/2026/12/scene-08-hidden-channel-detail-768w.webp 768w, /wp-content/uploads/2026/12/scene-08-hidden-channel-detail-1024w.webp 1024w" sizes="(min-width: 960px) 36vw, 100vw" alt="" width="768" height="512">
		</figure>
		<div class="md-404__inner md-shell">
			<div class="md-404__header">
				<p class="md-404__eyebrow"><?php echo esc_html( $strings['eyebrow'] ); ?></p>
				<h1 id="md-404-title" class="md-404__title"><?php echo esc_html( $strings['title'] ); ?></h1>
				<p class="md-404__lede"><?php echo esc_html( $strings['lede'] ); ?></p>
			</div>

			<div class="md-404__grid">
				<a class="md-404__card" href="<?php echo esc_url( $url( '/' ) ); ?>">
					<span class="md-404__card-body">
						<span class="md-404__card-title"><?php echo esc_html( $strings['cta_home'] ); ?></span>
						<span class="md-404__card-sub"><?php echo esc_html( $strings['cta_home_sub'] ); ?></span>
					</span>
					<span class="md-404__card-arrow" aria-hidden="true"><?php echo 'ar' === $lang ? '←' : '→'; ?></span>
				</a>

				<a class="md-404__card" href="<?php echo esc_url( $url( '/patterns/' ) ); ?>">
					<span class="md-404__card-body">
						<span class="md-404__card-title"><?php echo esc_html( $strings['cta_patterns'] ); ?></span>
						<span class="md-404__card-sub"><?php echo esc_html( $strings['cta_pat_sub'] ); ?></span>
					</span>
					<span class="md-404__card-arrow" aria-hidden="true"><?php echo 'ar' === $lang ? '←' : '→'; ?></span>
				</a>

				<a class="md-404__card" href="<?php echo esc_url( $url( '/project-gallery/' ) ); ?>">
					<span class="md-404__card-body">
						<span class="md-404__card-title"><?php echo esc_html( $strings['cta_gallery'] ); ?></span>
						<span class="md-404__card-sub"><?php echo esc_html( $strings['cta_gal_sub'] ); ?></span>
					</span>
					<span class="md-404__card-arrow" aria-hidden="true"><?php echo 'ar' === $lang ? '←' : '→'; ?></span>
				</a>

				<a
					class="md-404__card md-404__card--primary"
					href="#open-quote"
					data-quote-source="error-404"
					data-source-page="404"
					data-source-module="404-hero"
					data-source-button="quote"
				>
					<span class="md-404__card-body">
						<span class="md-404__card-title"><?php echo esc_html( $strings['cta_quote'] ); ?></span>
						<span class="md-404__card-sub"><?php echo esc_html( $strings['cta_quote_sub'] ); ?></span>
					</span>
					<span class="md-404__card-arrow" aria-hidden="true"><?php echo 'ar' === $lang ? '←' : '→'; ?></span>
				</a>
			</div>
		</div>
	</section>
	<?php
	get_footer();
} )();
