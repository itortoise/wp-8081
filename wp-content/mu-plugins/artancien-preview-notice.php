<?php
/**
 * Plugin Name: Artancien Preview Notice
 * Description: Marks local preview content transparently on both demo storefronts.
 */
add_action('wp_footer', function () {
    if (is_admin()) return;
    echo '<div class="artancien-preview-note" style="padding:10px 16px;text-align:center;font-size:12px;line-height:1.4;opacity:.75;border-top:1px solid rgba(128,128,128,.22)">Preview store for theme comparison. Product prices, descriptions and illustrations are sample content.</div>';
}, 20);
