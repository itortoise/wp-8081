<?php
/**
 * Idempotent demo storefront seed script.
 * Run via: wp --path=<site> eval-file .demo/seed.php
 */

require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/taxonomy.php';

define('DEMO_ASSET_DIR', ABSPATH . '.demo/assets/');
$stylesheet = get_stylesheet();
$site_url = untrailingslashit(get_option('siteurl'));

function demo_log($msg) {
    WP_CLI::log('[seed] ' . $msg);
}

function demo_media($filename, $title) {
    $existing = get_posts([
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'posts_per_page' => 1,
        'meta_key' => '_demo_asset_key',
        'meta_value' => $filename,
        'fields' => 'ids',
    ]);
    if (!empty($existing)) {
        return (int) $existing[0];
    }
    $src = DEMO_ASSET_DIR . $filename;
    if (!file_exists($src)) {
        throw new Exception("Missing asset: " . $src);
    }
    $tmp = wp_tempnam($filename);
    copy($src, $tmp);
    $file_array = [
        'name' => $filename,
        'type' => 'image/jpeg',
        'tmp_name' => $tmp,
        'error' => 0,
        'size' => filesize($tmp),
    ];
    $id = media_handle_sideload($file_array, 0, $title);
    if (is_wp_error($id)) {
        @unlink($tmp);
        throw new Exception('Sideload failed for ' . $filename . ': ' . $id->get_error_message());
    }
    update_post_meta($id, '_demo_asset_key', $filename);
    update_post_meta($id, '_wp_attachment_image_alt', $title);
    demo_log("Imported media $filename -> #$id");
    return (int) $id;
}

// 1. Site basics & WooCommerce settings
update_option('blogname', 'Artancien');
update_option('blogdescription', 'Magnetic phone fill lights for everyday creators');
update_option('WPLANG', 'en_US');
update_option('woocommerce_coming_soon', 'no');
update_option('woocommerce_currency', 'USD');
update_option('woocommerce_default_country', 'US');
update_option('woocommerce_cod_settings', [
    'enabled' => 'yes',
    'title' => 'Test payment (no charge)',
    'description' => 'Local preview checkout method. No real payment is collected.',
    'instructions' => '',
    'enable_for_methods' => [],
    'enable_for_virtual' => 'yes',
]);
update_option('woocommerce_default_customer_address', 'base');
update_option('woocommerce_price_num_decimals', '2');
update_option('woocommerce_price_decimal_sep', '.');
update_option('woocommerce_price_thousand_sep', ',');
update_option('permalink_structure', '/%postname%/');

// Clean default sample page if present
$sample = get_page_by_path('sample-page', OBJECT, 'page');
if ($sample && $sample->post_status !== 'trash') {
    wp_trash_post($sample->ID);
}
$hello = get_page_by_path('hello-world', OBJECT, 'post');
if ($hello) {
    wp_delete_post($hello->ID, true);
}

// Product categories
$cat_map = [];
foreach ([
    'Magnetic Fill Lights' => 'magnetic-fill-lights',
    'Ring Fill Lights' => 'ring-fill-lights',
    'Pocket Fill Lights' => 'pocket-fill-lights',
    'Bundles & Stands' => 'bundles-stands',
] as $name => $slug) {
    $term = term_exists($name, 'product_cat');
    if (!$term) {
        $term = wp_insert_term($name, 'product_cat', ['slug' => $slug]);
    }
    if (is_wp_error($term)) {
        throw new Exception('Term error: ' . $term->get_error_message());
    }
    $cat_map[$slug] = (int) $term['term_id'];
}

// Global Color attribute
$attributes = wc_get_attribute_taxonomies();
$attr_id = 0;
foreach ($attributes as $a) {
    if ($a->attribute_name === 'color') {
        $attr_id = (int) $a->attribute_id;
    }
}
if (!$attr_id) {
    $attr_id = (int) wc_create_attribute([
        'name' => 'Color',
        'slug' => 'color',
        'type' => 'select',
        'order_by' => 'menu_order',
        'has_archives' => false,
    ]);
}
delete_transient('wc_attribute_taxonomies');
$color_tax = wc_attribute_taxonomy_name('color');
if (!taxonomy_exists($color_tax)) {
    wc_register_attribute_taxonomies();
}
if (!taxonomy_exists($color_tax)) {
    register_taxonomy($color_tax, ['product'], ['label' => 'Color', 'public' => true, 'hierarchical' => false]);
}
$color_terms = ['Graphite', 'Pearl', 'Blush'];
foreach ($color_terms as $ct) {
    if (!term_exists($ct, $color_tax)) {
        wp_insert_term($ct, $color_tax, ['slug' => sanitize_title($ct)]);
    }
}
$attr_tax_obj = get_taxonomy($color_tax);
demo_log("Color attribute id=$attr_id taxonomy=$color_tax registered=" . ($attr_tax_obj ? 'yes' : 'no'));

function demo_product_desc($tagline, $bullets) {
    $html = '<p>' . esc_html($tagline) . '</p><h3>Highlights</h3><ul>';
    foreach ($bullets as $b) {
        $html .= '<li>' . esc_html($b) . '</li>';
    }
    $html .= '</ul><h3>Everyday use</h3><p>Built for phone-first creators, remote workers and travelers who want a simple, soft fill light without carrying bulky studio gear. Snap it on, dial in the look, and fold it away when you are done.</p>';
    $html .= '<p><em>Preview listing: pricing and product descriptions are sample content created to compare themes.</em></p>';
    return $html;
}

function demo_get_product_by_slug_or_sku($slug, $sku) {
    $p = get_page_by_path($slug, OBJECT, 'product');
    if ($p) {
        return wc_get_product($p->ID);
    }
    if ($sku) {
        $id = wc_get_product_id_by_sku($sku);
        if ($id) {
            return wc_get_product($id);
        }
    }
    return null;
}

$product_ids = [];

// Product 1: Variable MagSnap
$m_main = demo_media('magsnap-graphite.jpg', 'Artancien MagSnap magnetic phone fill light in graphite');
$m_gal  = [demo_media('magsnap-pearl.jpg', 'Artancien MagSnap in Pearl'), demo_media('magsnap-blush.jpg', 'Artancien MagSnap in Blush'), demo_media('magsnap-attached.jpg', 'MagSnap magnetic light mounted on a phone'), demo_media('magsnap-detail.jpg', 'MagSnap diffuser and control layout detail')];

$magsnap = demo_get_product_by_slug_or_sku('magsnap-magnetic-phone-fill-light', 'ART-MAG');
if (!$magsnap || !$magsnap->is_type('variable')) {
    $magsnap = new WC_Product_Variable();
} else {
    foreach ($magsnap->get_children() as $vid) {
        wp_delete_post($vid, true);
    }
}
$magsnap->set_name('Artancien MagSnap Magnetic Phone Fill Light');
$magsnap->set_slug('magsnap-magnetic-phone-fill-light');
$magsnap->set_status('publish');
$magsnap->set_catalog_visibility('visible');
$magsnap->set_description(demo_product_desc('A pocket-sized magnetic LED fill light that snaps onto compatible phone mounts and folds flat for your everyday bag.', [
    'Magnetic rear mount designed for quick on-and-off attachment',
    'Frosted diffuser panel for a soft, even fill on faces',
    'Compact fold-flat body with onboard mode and brightness controls',
    'Available in Graphite, Pearl and Blush finishes',
]));
$magsnap->set_short_description('Snap-on magnetic fill light with a soft diffuser and fold-flat body — three finishes available.');
$magsnap->set_category_ids([$cat_map['magnetic-fill-lights']]);
$magsnap->set_image_id($m_main);
$magsnap->set_gallery_image_ids($m_gal);
$magsnap->set_regular_price('39.99');
$magsnap->set_reviews_allowed(false);
$magsnap->set_menu_order(1);

$attr_obj = new WC_Product_Attribute();
$attr_obj->set_id($attr_id);
$attr_obj->set_name($color_tax);
$attr_obj->set_options($color_terms);
$attr_obj->set_variation(true);
$attr_obj->set_visible(true);
$magsnap->set_attributes([$attr_obj]);
$magsnap_id = $magsnap->save();

$var_map = [
    'Graphite' => [$m_main, 'ART-MAG-GRA', 25],
    'Pearl' => [$m_gal[0], 'ART-MAG-PRL', 25],
    'Blush' => [$m_gal[1], 'ART-MAG-BLS', 25],
];
foreach ($var_map as $label => $info) {
    $v = new WC_Product_Variation();
    $v->set_parent_id($magsnap_id);
    $v->set_attributes([$color_tax => sanitize_title($label)]);
    $v->set_sku($info[1]);
    $v->set_regular_price('39.99');
    $v->set_manage_stock(true);
    $v->set_stock_quantity($info[2]);
    $v->set_stock_status('instock');
    $v->set_image_id($info[0]);
    $v->save();
}
$magsnap->set_manage_stock(false);
$magsnap->set_stock_status('instock');
$magsnap->save();
wc_delete_product_transients($magsnap_id);
$product_ids['magsnap'] = $magsnap_id;
demo_log("Variable product MagSnap saved #$magsnap_id with " . count($var_map) . " variations");

// Simple products
$simple_specs = [
    [
        'key' => 'haloring',
        'name' => 'Artancien HaloRing Clip Fill Light',
        'slug' => 'haloring-clip-fill-light',
        'sku' => 'ART-HALO-BLK',
        'price' => '29.99',
        'stock' => 40,
        'cat' => 'ring-fill-lights',
        'order' => 2,
        'short' => 'Circular clip-on ring light that frames the face evenly for selfies, livestreams and video calls.',
        'tagline' => 'A classic ring-light look in a clip-on phone format, with a wide circular diffuser and fold-flat clamp.',
        'bullets' => [
            'Circular diffuser ring designed for soft front-facing illumination',
            'Top clamp mount keeps the phone camera centered in the frame',
            'Folds down for compact travel storage',
        ],
        'imgs' => ['haloring-main.jpg', 'haloring-night.jpg'],
        'alt' => 'Artancien HaloRing clip-on ring fill light',
    ],
    [
        'key' => 'slimbar',
        'name' => 'Artancien SlimBar Pocket Fill Light',
        'slug' => 'slimbar-pocket-fill-light',
        'sku' => 'ART-BAR-SLV',
        'price' => '24.99',
        'stock' => 35,
        'cat' => 'pocket-fill-lights',
        'order' => 3,
        'short' => 'Ultra-compact light bar with a rotary control dial and fold-out clip for minimalist phone kits.',
        'tagline' => 'Minimal shape, maximum portability — a slim light bar built for creators who pack light.',
        'bullets' => [
            'Narrow bar diffuser for directional fill on camera',
            'Knurled-style control dial for one-hand adjustments',
            'Slim clip base slips easily into a small pouch or pocket',
        ],
        'imgs' => ['slimbar-main.jpg', 'slimbar-alt.jpg'],
        'alt' => 'Artancien SlimBar pocket fill light bar',
    ],
    [
        'key' => 'deskit',
        'name' => 'Artancien Creator Desk Kit',
        'slug' => 'creator-desk-kit',
        'sku' => 'ART-KIT-01',
        'price' => '59.99',
        'stock' => 20,
        'cat' => 'bundles-stands',
        'order' => 4,
        'short' => 'Magnetic fill light paired with a compact foldable desk stand and branded storage box.',
        'tagline' => 'An easy desktop lighting starter set for desk video calls, tutorials and hands-free product clips.',
        'bullets' => [
            'Magnetic LED panel paired with a dedicated foldable mini stand',
            'Stable desktop footprint that leaves room for your phone and keyboard',
            'Includes minimal Artancien storage box for keeping the kit together',
        ],
        'imgs' => ['deskit-main.jpg', 'magsnap-attached.jpg', 'scene-desk.jpg'],
        'alt' => 'Artancien Creator Desk Kit with stand and box',
    ],
];

foreach ($simple_specs as $s) {
    $prod = demo_get_product_by_slug_or_sku($s['slug'], $s['sku']);
    if (!$prod || $prod->is_type('variable')) {
        $prod = new WC_Product_Simple();
    }
    $first_img = demo_media($s['imgs'][0], $s['alt']);
    $gal_ids = [];
    foreach ($s['imgs'] as $idx => $fn) {
        $gal_ids[] = ($idx === 0) ? $first_img : demo_media($fn, $s['alt']);
    }
    $prod->set_name($s['name']);
    $prod->set_slug($s['slug']);
    $prod->set_sku($s['sku']);
    $prod->set_status('publish');
    $prod->set_catalog_visibility('visible');
    $prod->set_regular_price($s['price']);
    $prod->set_price($s['price']);
    $prod->set_manage_stock(true);
    $prod->set_stock_quantity($s['stock']);
    $prod->set_stock_status('instock');
    $prod->set_reviews_allowed(false);
    $prod->set_category_ids([$cat_map[$s['cat']]]);
    $prod->set_image_id($first_img);
    $prod->set_gallery_image_ids($gal_ids);
    $prod->set_description(demo_product_desc($s['tagline'], $s['bullets']));
    $prod->set_short_description($s['short']);
    $prod->set_menu_order($s['order']);
    $pid = $prod->save();
    $product_ids[$s['key']] = $pid;
    wc_delete_product_transients($pid);
    demo_log("Simple product {$s['name']} saved #$pid");
}

// Ensure WooCommerce page bindings
$shop_page = get_page_by_path('shop', OBJECT, 'page');
if ($shop_page) update_option('woocommerce_shop_page_id', $shop_page->ID);

// Pages helper
function demo_upsert_page($slug, $title, $content, $template = '') {
    $existing = get_page_by_path($slug, OBJECT, 'page');
    $args = [
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_name' => $slug,
        'post_title' => $title,
        'post_content' => $content,
    ];
    if ($existing) {
        $args['ID'] = $existing->ID;
        wp_update_post($args);
        $id = $existing->ID;
    } else {
        $id = wp_insert_post($args);
    }
    if ($template && !empty($template)) {
        update_post_meta($id, '_wp_page_template', $template);
    }
    return (int) $id;
}

// Images for homepage blocks
$hero_img_id = demo_media('hero-magnetic.jpg', 'Artancien magnetic fill light hero illustration');
$scene_desk_id = demo_media('scene-desk.jpg', 'Phone fill light on a clean workspace');
$scene_evening_id = demo_media('scene-evening.jpg', 'Soft fill light in an evening creator setup');
$hero_url = wp_get_attachment_image_url($hero_img_id, 'full');
$scene_desk_url = wp_get_attachment_image_url($scene_desk_id, 'large');

$ids_csv = implode(',', array_values($product_ids));

$home_content = <<<HTML
<!-- wp:cover {"url":"{$hero_url}","id":{$hero_img_id},"dimRatio":40,"overlayColor":"#101520","contentPosition":"center left","minHeight":640,"align":"full","style":{"spacing":{"padding":{"top":"64px","bottom":"64px","left":"6vw","right":"6vw"}}}} -->
<div class="wp-block-cover alignfull has-custom-content-position is-position-center-left" style="padding-top:64px;padding-right:6vw;padding-bottom:64px;padding-left:6vw;min-height:640px"><span aria-hidden="true" class="wp-block-cover__background has-background-dim" style="background-color:#101520;opacity:0.4"></span><img class="wp-block-cover__image-background wp-image-{$hero_img_id}" alt="Magnetic fill light on phone" src="{$hero_url}" style="object-position:62% 50%" data-object-fit="cover" data-object-position="62% 50%"/><div class="wp-block-cover__inner-container"><!-- wp:paragraph {"style":{"typography":{"textTransform":"uppercase","letterSpacing":"0.14em","fontSize":"13px"}}} -->
<p style="font-size:13px;letter-spacing:0.14em;text-transform:uppercase">Magnetic phone fill lights</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1,"style":{"typography":{"fontSize":"clamp(2.4rem, 5vw, 4.2rem)","lineHeight":"1.08"}}} -->
<h1 class="wp-block-heading" style="font-size:clamp(2.4rem, 5vw, 4.2rem);line-height:1.08">Soft light.<br>Anywhere you shoot.</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"style":{"typography":{"fontSize":"18px"}}} -->
<p style="font-size:18px">Pocket-sized magnetic fill lights for phone photography, video calls and late-night creation. Clean light without bulky gear.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"left"}} -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="{$site_url}/shop/">Shop fill lights</a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="{$site_url}/blog/">Read lighting guides</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div></div>
<!-- /wp:cover -->

<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"48px","bottom":"24px"}}}} -->
<div class="wp-block-group alignwide" style="padding-top:48px;padding-bottom:24px"><!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"level":3,"style":{"typography":{"fontSize":"21px"}}} -->
<h3 class="wp-block-heading" style="font-size:21px">Snap on in seconds</h3>
<!-- /wp:heading --><!-- wp:paragraph -->
<p>Magnetic mounting makes it easy to move from filming to calls and back without rearranging clamps.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"level":3,"style":{"typography":{"fontSize":"21px"}}} -->
<h3 class="wp-block-heading" style="font-size:21px">Soft, flattering glow</h3>
<!-- /wp:heading --><!-- wp:paragraph -->
<p>Frosted diffuser panels spread light gently across your features instead of pointing harsh light directly at the camera.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"level":3,"style":{"typography":{"fontSize":"21px"}}} -->
<h3 class="wp-block-heading" style="font-size:21px">Pocket-ready design</h3>
<!-- /wp:heading --><!-- wp:paragraph -->
<p>Fold-flat shapes and compact stands keep your everyday carry light while giving your phone light room to breathe.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"36px","bottom":"48px"}}}} -->
<div class="wp-block-group alignwide" style="padding-top:36px;padding-bottom:48px"><!-- wp:heading -->
<h2 class="wp-block-heading">Featured fill lights</h2>
<!-- /wp:heading --><!-- wp:paragraph {"textColor":"contrast"} -->
<p class="has-contrast-color has-text-color">Sample catalog with variations, stock and multiple gallery angles.</p>
<!-- /wp:paragraph --><!-- wp:shortcode -->
[products ids="{$ids_csv}" limit="4" columns="4" orderby="menu_order" order="ASC"]
<!-- /wp:shortcode --><!-- wp:buttons {"layout":{"type":"flex","justifyContent":"center"},"style":{"spacing":{"margin":{"top":"28px"}}}} -->
<div class="wp-block-buttons" style="margin-top:28px"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="{$site_url}/shop/">Browse all products</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"24px","bottom":"56px"}}}} -->
<div class="wp-block-group alignwide" style="padding-top:24px;padding-bottom:56px"><!-- wp:columns {"verticalAlignment":"center"} -->
<div class="wp-block-columns are-vertically-aligned-center"><!-- wp:column {"verticalAlignment":"center"} -->
<div class="wp-block-column is-vertically-aligned-center"><!-- wp:image {"id":{$scene_desk_id},"sizeSlug":"large","style":{"border":{"radius":"12px"}}} -->
<figure class="wp-block-image size-large has-custom-border"><img src="{$scene_desk_url}" alt="Desk lighting setup" class="wp-image-{$scene_desk_id} has-custom-border" style="border-radius:12px"/></figure>
<!-- /wp:image --></div>
<!-- /wp:column -->

<!-- wp:column {"verticalAlignment":"center"} -->
<div class="wp-block-column is-vertically-aligned-center"><!-- wp:heading -->
<h2 class="wp-block-heading">Lighting made for real desks and real schedules</h2>
<!-- /wp:heading --><!-- wp:paragraph -->
<p>Most phone lighting moments happen after sunset, next to a window, or between meetings at a small desk. Artancien lights are designed around those everyday moments — small enough to live beside your laptop and simple enough to use without a lighting diagram.</p>
<!-- /wp:paragraph --><!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="{$site_url}/about/">About Artancien</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","style":{"spacing":{"padding":{"top":"32px","bottom":"64px"}}}} -->
<div class="wp-block-group alignwide" style="padding-top:32px;padding-bottom:64px"><!-- wp:heading -->
<h2 class="wp-block-heading">Guides &amp; lighting notes</h2>
<!-- /wp:heading --><!-- wp:latest-posts {"postsToShow":3,"postLayout":"grid","columns":3,"displayFeaturedImage":true,"featuredImageSizeSlug":"large","displayPostDate":true,"displayPostContent":true,"excerptLength":18,"addLinkToFeaturedImage":true} /--></div>
<!-- /wp:group -->
HTML;

$home_id = demo_upsert_page('home', 'Home', $home_content);
if (file_exists(get_theme_root() . '/' . get_stylesheet() . '/templates/page-no-title.html')) {
    update_post_meta($home_id, '_wp_page_template', 'page-no-title.html');
} else {
    delete_post_meta($home_id, '_wp_page_template');
}
$blog_id = demo_upsert_page('blog', 'Blog', '<!-- wp:paragraph --><p>Practical notes on phone lighting, desk setups and small-space content creation.</p><!-- /wp:paragraph -->');

$about_content = <<<HTML
<!-- wp:heading -->
<h2 class="wp-block-heading">Simple light for everyday phone creation</h2>
<!-- /wp:heading --><!-- wp:paragraph -->
<p>Artancien is presented here as a demo brand for comparing two WordPress + WooCommerce storefront stacks: Blocksy and Ollie. Our sample lineup focuses on compact phone fill lights for creators, remote workers and travelers.</p>
<!-- /wp:paragraph --><!-- wp:paragraph -->
<p>This page and the rest of the catalog are preview content on a local test site. Product prices, descriptions and illustrations are sample assets rather than real commercial offers.</p>
<!-- /wp:paragraph -->
HTML;
$about_id = demo_upsert_page('about', 'About', $about_content);

$contact_content = <<<HTML
<!-- wp:paragraph -->
<p>This is a local preview store created to compare Blocksy + WooCommerce and Ollie + WooCommerce. For customer support, shipping or policy pages on a production store, real merchant contact details and policies will be added before launch.</p>
<!-- /wp:paragraph -->
HTML;
$contact_id = demo_upsert_page('contact', 'Contact', $contact_content);

update_option('show_on_front', 'page');
update_option('page_on_front', $home_id);
update_option('page_for_posts', $blog_id);

// Blog categories & posts
$cat_guides = wp_insert_term('Lighting Guides', 'category');
$cat_guides_id = is_wp_error($cat_guides) ? (int) get_cat_ID('Lighting Guides') : (int) $cat_guides['term_id'];
$cat_tips = wp_insert_term('Creator Setup', 'category');
$cat_tips_id = is_wp_error($cat_tips) ? (int) get_cat_ID('Creator Setup') : (int) $cat_tips['term_id'];

$posts_data = [
    [
        'slug' => 'warm-vs-cool-light-mood',
        'title' => 'Warm vs. Cool Light: How Color Tone Changes a Phone Shot',
        'img' => 'blog-color-mood.jpg',
        'cat' => $cat_guides_id,
        'date' => gmdate('Y-m-d H:i:s', time() - 86400 * 5),
        'excerpt' => 'A simple guide to choosing warmer or cooler fill light for portraits, desk videos and evening clips.',
        'content' => '<p>Color tone is often the first thing you notice in a phone portrait, even before sharpness or background blur. Warm fill light leans amber and feels relaxed and cozy; cool fill light leans daylight-blue and feels crisp and clean.</p><h3>Match the light you already have</h3><p>If you are sitting near a sunny window, a neutral-to-cool fill light blends naturally with daylight. If you are filming in a room lit by warm table lamps in the evening, warming up your fill light helps it blend into the room instead of standing out as a white rectangle on your face.</p><h3>Keep skin tones consistent</h3><p>Avoid mixing very warm and very cool lights from opposite directions. Pick one dominant light source for mood, use your fill light to soften shadows, and check the preview on your phone screen before hitting record.</p>',
    ],
    [
        'slug' => 'fill-light-angle-for-soft-shadows',
        'title' => 'Where to Place a Fill Light for Softer Facial Shadows',
        'img' => 'blog-light-angle.jpg',
        'cat' => $cat_guides_id,
        'date' => gmdate('Y-m-d H:i:s', time() - 86400 * 3),
        'excerpt' => 'Small angle adjustments make a bigger difference than turning brightness all the way up.',
        'content' => '<p>Putting a small light directly under your phone screen often creates flat, upward-facing shadows. Instead, try placing a fill light slightly above eye level and a little to one side of the camera lens.</p><h3>The 30–45 degree starting point</h3><p>A simple starting position is about 30 to 45 degrees off to the side of your camera, angled slightly down toward your face. From there, adjust brightness until shadows look softened rather than erased completely.</p><h3>Distance matters</h3><p>Moving a small light a little closer to your face usually produces softer-looking light on skin than keeping it far away at maximum brightness. Just keep it out of your own view of the screen.</p>',
    ],
    [
        'slug' => 'minimal-phone-creator-desk-setup',
        'title' => 'A Minimal Desk Setup for Evening Content Creation',
        'img' => 'blog-pocket-light.jpg',
        'cat' => $cat_tips_id,
        'date' => gmdate('Y-m-d H:i:s', time() - 86400),
        'excerpt' => 'What to keep on a small desk when filming product clips or recording quick talking-head videos at night.',
        'content' => '<p>You do not need a dedicated studio corner to film clean phone clips. A sturdy phone stand, one compact fill light and a tidy background cover most casual filming situations.</p><h3>Start with a clean background</h3><p>Before reaching for brighter lights, clear one small patch of background behind your phone. A plain wall, a bookshelf corner or a neat desk surface keeps attention on your subject.</p><h3>Pack away what you do not use</h3><p>Keeping your lighting kit small enough to put away in a drawer makes it much more likely you will actually use it on weekday evenings.</p>',
    ],
];

foreach ($posts_data as $p) {
    $existing = get_page_by_path($p['slug'], OBJECT, 'post');
    $img_id = demo_media($p['img'], $p['title']);
    $args = [
        'post_type' => 'post',
        'post_status' => 'publish',
        'post_name' => $p['slug'],
        'post_title' => $p['title'],
        'post_content' => $p['content'],
        'post_excerpt' => $p['excerpt'],
        'post_date' => $p['date'],
        'post_date_gmt' => $p['date'],
        'post_category' => [$p['cat']],
    ];
    if ($existing) {
        $args['ID'] = $existing->ID;
        wp_update_post($args);
        $pid = $existing->ID;
    } else {
        $pid = wp_insert_post($args);
    }
    set_post_thumbnail($pid, $img_id);
    wp_set_post_tags($pid, ['phone lighting', 'fill light', 'mobile photography'], true);
    demo_log("Post saved #$pid {$p['title']}");
}

$footer_content = <<<HTML
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"56px","bottom":"40px"}},"color":{"background":"#141922","text":"#E8ECF4"}}} -->
<div class="wp-block-group alignfull has-text-color has-background" style="background-color:#141922;color:#E8ECF4;padding-top:56px;padding-bottom:40px"><!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group"><!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"level":4} -->
<h4 class="wp-block-heading">Artancien</h4>
<!-- /wp:heading --><!-- wp:paragraph -->
<p>Pocket-sized magnetic fill lights for phone photography, video calls and everyday creation.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"level":4} -->
<h4 class="wp-block-heading">Explore</h4>
<!-- /wp:heading --><!-- wp:paragraph -->
<p><a href="{$site_url}/shop/" style="color:#E8ECF4">Shop all lights</a><br><a href="{$site_url}/blog/" style="color:#E8ECF4">Lighting guides</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"level":4} -->
<h4 class="wp-block-heading">Brand</h4>
<!-- /wp:heading --><!-- wp:paragraph -->
<p><a href="{$site_url}/about/" style="color:#E8ECF4">About Artancien</a><br><a href="{$site_url}/contact/" style="color:#E8ECF4">Contact</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --><!-- wp:paragraph {"style":{"typography":{"fontSize":"13px"}}} -->
<p style="font-size:13px">© 2026 Artancien · Preview storefront for theme comparison</p>
<!-- /wp:paragraph --></div></div>
<!-- /wp:group -->
HTML;

// Navigation
$menu_name = 'Artancien Main Menu';
$menu_obj = wp_get_nav_menu_object($menu_name);
if (!$menu_obj) {
    $menu_id = wp_create_nav_menu($menu_name);
} else {
    $menu_id = $menu_obj->term_id;
    foreach (wp_get_nav_menu_items($menu_id) ?: [] as $item) {
        wp_delete_post($item->ID, true);
    }
}
$menu_links = [
    ['title' => 'Home', 'url' => $site_url . '/'],
    ['title' => 'Shop', 'url' => $site_url . '/shop/'],
    ['title' => 'Blog', 'url' => $site_url . '/blog/'],
    ['title' => 'About', 'url' => $site_url . '/about/'],
    ['title' => 'Contact', 'url' => $site_url . '/contact/'],
];
foreach ($menu_links as $l) {
    wp_update_nav_menu_item($menu_id, 0, [
        'menu-item-title' => $l['title'],
        'menu-item-url' => $l['url'],
        'menu-item-status' => 'publish',
        'menu-item-type' => 'custom',
    ]);
}
$locations = get_theme_mod('nav_menu_locations') ?: [];
$locations['menu_1'] = $menu_id;
$locations['menu_mobile'] = $menu_id;
$locations['footer'] = $menu_id;
set_theme_mod('nav_menu_locations', $locations);

if (get_stylesheet() === 'ollie') {
    $footer_existing = get_posts(['post_type' => 'wp_template_part', 'name' => 'footer', 'post_status' => 'any', 'posts_per_page' => 1]);
    $f_args = [
        'post_type' => 'wp_template_part',
        'post_status' => 'publish',
        'post_name' => 'footer',
        'post_title' => 'Footer',
        'post_content' => $footer_content,
    ];
    if (!empty($footer_existing)) {
        $f_args['ID'] = $footer_existing[0]->ID;
        wp_update_post($f_args);
        $fid = $footer_existing[0]->ID;
    } else {
        $fid = wp_insert_post($f_args);
    }
    wp_set_object_terms($fid, 'ollie', 'wp_theme');
    wp_set_object_terms($fid, 'footer', 'wp_template_part_area');
    clean_post_cache($fid);
    demo_log("Ollie DB footer template part saved #$fid");
}

// FSE navigation block update (Ollie)
$nav_posts = get_posts(['post_type' => 'wp_navigation', 'post_status' => 'publish', 'posts_per_page' => 5]);
if (!empty($nav_posts)) {
    $inner = '';
    foreach ($menu_links as $l) {
        $inner .= '<!-- wp:navigation-link ' . json_encode(['label' => $l['title'], 'type' => 'custom', 'url' => $l['url'], 'kind' => 'custom'], JSON_UNESCAPED_SLASHES) . ' /-->';
    }
    foreach ($nav_posts as $np) {
        wp_update_post(['ID' => $np->ID, 'post_content' => $inner]);
    }
    demo_log('Updated ' . count($nav_posts) . ' wp_navigation posts');
}

// Custom CSS stored in DB and mirrored to .demo/custom.css
$css_file = ABSPATH . '.demo/custom.css';
if (file_exists($css_file)) {
    $css = str_replace('__HOME_ID__', (string) $home_id, file_get_contents($css_file));
    $all_css = get_posts(['post_type' => 'custom_css', 'post_status' => 'any', 'posts_per_page' => 20]);
    $target_id = 0;
    foreach ($all_css as $cp) {
        if ($cp->post_name === $stylesheet && !$target_id) {
            $target_id = $cp->ID;
        } else {
            wp_delete_post($cp->ID, true);
        }
    }
    if ($target_id) {
        wp_update_post(['ID' => $target_id, 'post_status' => 'publish', 'post_content' => $css]);
    } else {
        $target_id = wp_insert_post([
            'post_type' => 'custom_css',
            'post_status' => 'publish',
            'post_title' => $stylesheet,
            'post_name' => $stylesheet,
            'post_content' => $css,
        ]);
    }
    set_theme_mod('custom_css_post_id', $target_id);
}

// Flush rewrite rules so pretty permalinks work with Nginx
flush_rewrite_rules(true);
wp_cache_flush();

demo_log('Seed complete. Home=' . $home_id . ' Blog=' . $blog_id . ' Products=' . json_encode($product_ids));
