/**
 * Vendored files that `wp i18n make-pot` cannot scan in place (`vendor/` is
 * excluded). prepare-translate.js copies each one to `build/I18nScan/<name>`;
 * finish-translate.js maps the POT references back to `path`.
 *
 * @package
 */

const base = 'vendor/aegis/framework/';

module.exports = [
	{ path: base + 'src/Icons/Library.php', label: 'Icon library PHP' },
	{ path: 'vendor/aegis/icons/src/IconSets.php', label: 'Icon set labels PHP' },
	{ path: base + 'public/js/icon-block-editor.js', label: 'Icon block editor script' },
	{ path: base + 'public/js/marquee-editor.js', label: 'Marquee editor script' },
	{ path: base + 'public/js/newsletter-editor.js', label: 'Newsletter editor script' },
	{ path: base + 'public/js/svg-editor.js', label: 'SVG editor script' },
	{ path: base + 'src/BlockVariations/Svg.php', label: 'SVG variation PHP' },
	{ path: base + 'src/BlockVariations/Newsletter.php', label: 'Newsletter variation PHP' },
	{ path: base + 'src/BlockVariations/AccordionList.php', label: 'Accordion variation PHP' },
	{ path: base + 'src/CoreBlocks/Navigation.php', label: 'Navigation submenu PHP' },
	{ path: base + 'public/js/visibility-toggles.js', label: 'Visibility editor script' },
	{ path: base + 'public/js/query-enhancements-editor.js', label: 'Query Loop editor script' },
	{ path: base + 'src/BlockSettings/QueryEnhancements.php', label: 'Query Loop enhancements PHP' },
	{ path: base + 'src/BlockSettings/QueryNoResults.php', label: 'Query Loop no-results PHP' },
	{ path: base + 'src/BlockSettings/CopyToClipboard.php', label: 'Copy to clipboard PHP' },
	{ path: base + 'src/CoreBlocks/Heading.php', label: 'Heading PHP' },
	{ path: base + 'src/CoreBlocks/PostExcerpt.php', label: 'Post excerpt PHP' },
	{ path: base + 'src/CoreBlocks/PostTerms.php', label: 'Post terms PHP' },
	{ path: base + 'src/CoreBlocks/PostTitle.php', label: 'Post title PHP' },
	{ path: base + 'src/CoreBlocks/QueryTitle.php', label: 'Query title PHP' },
	{ path: base + 'src/CoreBlocks/TableOfContents.php', label: 'Table of contents PHP' },
	{ path: base + 'src/DesignSystem/BlockStyles.php', label: 'Block styles PHP' },
	{ path: base + 'src/DesignSystem/BuilderNotice.php', label: 'Builder notice PHP' },
	{ path: base + 'src/DesignSystem/Embed.php', label: 'Embed PHP' },
	{ path: base + 'src/DesignSystem/NavigationOverlay.php', label: 'Navigation overlay PHP' },
	{ path: base + 'src/Integrations/MetaBox.php', label: 'Meta Box PHP' },
	{ path: base + 'src/Integrations/WooCommerce/ProductGalleryLightbox.php', label: 'Product gallery lightbox PHP' },
	{ path: base + 'src/Integrations/WooCommerce/SaleBadge.php', label: 'Sale badge PHP' },
	{ path: 'vendor/aegis/icons/src/Icon.php', label: 'Icon PHP' },
];
