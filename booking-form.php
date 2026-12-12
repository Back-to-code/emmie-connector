<?php

declare(strict_types = 1);

\defined('ABSPATH') || exit;

add_shortcode('emmie_kennismaking', 'wp2emmie_render_booking_form');
// The plugin's own intake form gave way to Emmie's (EMMIE-4275); pages that still carry its shortcode show the same form.
add_shortcode('wp2emmie_form', 'wp2emmie_render_booking_form');

/**
 * Emmie's introduction form, as Emmie's own script draws it into the page (EMMIE-2740). The base style follows the plugin
 * setting, unless the shortcode says opmaak="basis" or opmaak="geen". The form links to the site's own privacy statement.
 *
 * @param array<string, string>|string $atts
 */
function wp2emmie_render_booking_form(array|string $atts = []): string
{
    $atts = shortcode_atts(['opmaak' => ''], $atts, 'emmie_kennismaking');
    $origin = wp2emmie_emmie_origin();

    if ($origin === '' || !get_option('wp2emmie_token_is_valid')) {
        return current_user_can('manage_options')
            ? '<p class="wp2emmie-notice">' . esc_html__('The introduction form is not shown: enter the API address and connection code from Emmie in the plugin settings. Visitors see nothing here.', 'emmie-connector') . '</p>'
            : '';
    }

    $base_style = $atts['opmaak'] === '' ? (bool) get_option('wp2emmie_booking_base_style') : $atts['opmaak'] === 'basis';

    // Emmie serves its own widget, and its version follows Emmie, not this plugin.
    // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
    wp_enqueue_script('wp2emmie-kennismaking', $origin . '/kennismaking/widget.js', [], null, ['strategy' => 'async', 'in_footer' => true]);

    // The script replaces the link with the form; when the script cannot load, the visitor still reaches Emmie's booking page.
    return '<div data-emmie-kennismaking' . ($base_style ? ' data-opmaak="basis"' : '') . ' data-privacy="' . esc_url(wp2emmie_privacy_policy_url()) . '"><p><a href="' . esc_url($origin . '/kennismaking') . '">'
        . esc_html__('Plan an introductory meeting', 'emmie-connector') . '</a></p></div>';
}
