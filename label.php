<?php

declare(strict_types = 1);

\defined('ABSPATH') || exit;

/** The four shapes of the label, with the size each picture is drawn at: the same as the code Emmie itself offers. */
const WP2EMMIE_LABEL_SHAPES = [
    'liggend' => [286, 48],
    'liggend-donker' => [286, 48],
    'zegel' => [168, 156],
    'tekstregel' => [308, 20],
];

add_shortcode('emmie_label', 'wp2emmie_render_label_shortcode');
add_action('init', 'wp2emmie_register_label_block');
add_action('wp_footer', 'wp2emmie_render_label_in_footer');

// A changed connection asks Emmie again, instead of showing another organisation's label for the rest of the hour.
foreach (['wp2emmie_api_url', 'wp2emmie_api_token', 'wp2emmie_token_is_valid', 'wp2emmie_label_in_footer'] as $wp2emmie_option) {
    add_action('update_option_' . $wp2emmie_option, 'wp2emmie_forget_label', 10, 0);
    add_action('add_option_' . $wp2emmie_option, 'wp2emmie_forget_label', 10, 0);
}

function wp2emmie_forget_label(): void
{
    delete_transient('wp2emmie_label_key');
}

/**
 * The key of the organisation's page on emmie.nl, or an empty string while the label is off in Emmie. The answer is kept
 * for an hour. When Emmie does not answer, the label stays away for five minutes, so a page never waits on every visit.
 */
function wp2emmie_label_key(): string
{
    $origin = wp2emmie_emmie_origin();
    $token = (string) get_option('wp2emmie_api_token');

    if ($origin === '' || $token === '' || !get_option('wp2emmie_token_is_valid')) {
        return '';
    }

    $kept = get_transient('wp2emmie_label_key');

    if (\is_string($kept)) {
        return $kept;
    }

    $response = wp_remote_get($origin . '/api/plugin-label', [
        'timeout' => 3,
        'headers' => [
            'X-API-KEY' => (string) (new WP2Emmie_Data_Encryption)->decrypt($token),
            'Accept' => 'application/json',
        ],
    ]);

    $answered = wp_remote_retrieve_response_code($response) === 200;
    $body = $answered ? json_decode(wp_remote_retrieve_body($response), true) : null;
    $key = \is_array($body) && \is_string($body['page_key'] ?? null) && preg_match('/\A[a-z0-9]{24}\z/', $body['page_key']) === 1 ? $body['page_key'] : '';

    set_transient('wp2emmie_label_key', $key, $answered ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS);

    return $key;
}

/**
 * [emmie_label]: the label on a line of its own, so a theme lines it up with the text around it.
 *
 * @param array<string, string>|string $atts
 */
function wp2emmie_render_label_shortcode(array|string $atts = []): string
{
    $label = wp2emmie_render_label(shortcode_atts(['vorm' => 'liggend'], $atts, 'emmie_label')['vorm']);

    return $label === '' ? '' : '<div class="wp2emmie-label">' . $label . '</div>';
}

/**
 * The label as Emmie's own code shows it: a link and a picture, without a script. Emmie keeps the picture empty while the
 * label is not active (EMMIE-4869). Visitors get nothing while it is off; an administrator reads why.
 */
function wp2emmie_render_label(string $shape): string
{
    $shape = isset(WP2EMMIE_LABEL_SHAPES[$shape]) ? $shape : 'liggend';
    $key = wp2emmie_label_key();

    if ($key === '') {
        return current_user_can('manage_options')
            ? '<p class="wp2emmie-notice">' . esc_html__('The label is not shown. Check that it is switched on in Emmie, under Settings > Label, and that the connection with Emmie works. Visitors see nothing here.', 'emmie-connector') . '</p>'
            : '';
    }

    [$width, $height] = WP2EMMIE_LABEL_SHAPES[$shape];
    $page = 'https://emmie.nl/label/' . $key;

    // The alternative text is the name of the label, so it is not translated.
    return \sprintf(
        '<a href="%s"><img src="%s" alt="Veilig vastgelegd in Emmie" width="%d" height="%d"></a>',
        esc_url($page),
        esc_url($page . '/' . $shape . '.svg'),
        $width,
        $height,
    );
}

function wp2emmie_render_label_in_footer(): void
{
    if (get_option('wp2emmie_label_in_footer') && wp2emmie_label_key() !== '') {
        echo '<div class="wp2emmie-label" style="padding:16px;text-align:center">' . wp_kses_post(wp2emmie_render_label('liggend')) . '</div>';
    }
}

/**
 * The block is drawn on the server, by the same function as the shortcode, so switching the label off in Emmie empties
 * the blocks that are already on a page too.
 */
function wp2emmie_register_label_block(): void
{
    wp_register_script(
        'wp2emmie-label-block',
        plugins_url('assets/js/label-block.js', WP2EMMIE_PLUGIN_FILE),
        ['wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render'],
        WP2EMMIE_VERSION,
        ['in_footer' => true],
    );
    wp_set_script_translations('wp2emmie-label-block', 'emmie-connector');

    register_block_type('emmie-connector/label', [
        'api_version' => 3,
        'title' => __('Emmie label', 'emmie-connector'),
        'description' => __('The label Veilig vastgelegd, with a link to your organisation\'s page on emmie.nl.', 'emmie-connector'),
        'category' => 'widgets',
        'icon' => 'shield',
        'attributes' => ['vorm' => ['type' => 'string', 'enum' => array_keys(WP2EMMIE_LABEL_SHAPES), 'default' => 'liggend']],
        'supports' => ['html' => false],
        'editor_script_handles' => ['wp2emmie-label-block'],
        'render_callback' => static function(array $attributes): string {
            $label = wp2emmie_render_label((string) ($attributes['vorm'] ?? 'liggend'));

            return $label === '' ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $label . '</div>';
        },
    ]);
}
