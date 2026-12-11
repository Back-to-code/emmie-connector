<?php

declare(strict_types = 1);

\defined('ABSPATH') || exit;

add_shortcode('wp2emmie_form', 'wp2emmie_render_form');
add_action('wp_enqueue_scripts', 'wp2emmie_register_form_assets');
add_action('template_redirect', 'wp2emmie_handle_submission');

/**
 * Sends a posted intake before the page is drawn. A sent intake redirects to the same page, which then shows only the
 * thank-you message (post/redirect/get): the visitor sees at once that it arrived, and reloading the page or going
 * back cannot send it again. A form whose page content does not hold the shortcode (a page builder) is still sent
 * where the form is drawn.
 */
function wp2emmie_handle_submission(): void
{
    $post = get_post();
    // This only detects a submission: wp2emmie_process_form() verifies the nonce before it reads any field.
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if (!isset($_POST['emmie_form_nonce']) || !is_singular() || !$post instanceof WP_Post || !has_shortcode($post->post_content, 'wp2emmie_form')) {
        return;
    }

    $result = wp2emmie_process_form();
    if ($result['success']) {
        wp_safe_redirect(add_query_arg('wp2emmie', 'sent') . '#wp2emmie-result', 303);
        exit;
    }

    wp2emmie_submission_result($result);
}

/**
 * The result of the submission this request handled, kept from wp2emmie_handle_submission() for the form.
 *
 * @param array{success: bool, errors: array<string, string>, values: array<string, string>, message: string, details: list<string>}|null $result
 * @return array{success: bool, errors: array<string, string>, values: array<string, string>, message: string, details: list<string>}|null
 */
function wp2emmie_submission_result(?array $result = null): ?array
{
    static $stored = null;
    if ($result !== null) {
        $stored = $result;
    }

    return $stored;
}

/**
 * What a visitor sees once the intake arrived: the thank-you message in place of the form, so nobody fills it in again.
 */
function wp2emmie_render_sent(): string
{
    return '<div id="wp2emmie-result" class="wp2emmie-result wp2emmie-result-success" role="status">'
        . '<p><strong>' . esc_html__('Thank you! Your information has been submitted.', 'emmie-connector') . '</strong></p>'
        . '<p>' . esc_html__('We will contact you soon. You do not need to fill in the form again.', 'emmie-connector') . '</p>'
        . '</div>'
        . '<p><a class="wp2emmie-booking-button button" href="' . esc_url(wp2emmie_booking_page_url()) . '">' . esc_html__('Plan an introductory meeting', 'emmie-connector') . '</a></p>';
}

function wp2emmie_register_form_assets(): void
{
    wp_register_style('wp2emmie-form', plugins_url('assets/css/form.css', WP2EMMIE_PLUGIN_FILE), [], WP2EMMIE_VERSION);
    wp_register_script('wp2emmie-form', plugins_url('assets/js/form.js', WP2EMMIE_PLUGIN_FILE), [], WP2EMMIE_VERSION, ['in_footer' => true]);
    // Google serves this script and versions it itself.
    // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
    wp_register_script('wp2emmie-recaptcha', 'https://www.google.com/recaptcha/api.js', [], null, ['strategy' => 'async', 'in_footer' => true]);

    // In the head on a page that holds the form, so the contact person's fields do not flash open.
    $post = get_post();
    if (is_singular() && $post instanceof WP_Post && has_shortcode($post->post_content, 'wp2emmie_form')) {
        wp_enqueue_style('wp2emmie-form');
    }
}

/**
 * Keeps the rows of each dropdown list that carry a non-empty scalar `name` (and `id`, except for referral sources,
 * which post their name), and drops the rest. Returns null without at least one location: submission requires one,
 * so without it the form cannot be sent.
 *
 * @return array<string, list<array<string, mixed>>>|null
 */
function wp2emmie_normalize_intake_options(mixed $options): ?array
{
    if (!\is_array($options)) {
        return null;
    }

    $filled = static fn(mixed $field): bool => is_scalar($field) && (string) $field !== '';
    $normalized = [];
    foreach (['locations' => true, 'income_situations' => true, 'contact_preferences' => true, 'referral_sources' => false] as $list => $needs_id) {
        $normalized[$list] = [];
        foreach (\is_array($options[$list] ?? null) ? $options[$list] : [] as $row) {
            if (\is_array($row) && $filled($row['name'] ?? null) && (!$needs_id || $filled($row['id'] ?? null))) {
                $normalized[$list][] = $row;
            }
        }
    }

    return $normalized['locations'] === [] ? null : $normalized;
}

/**
 * Fetch intake form options from the API, cached in a transient for 1 hour. Returns null when Emmie gives no
 * usable options; only a usable payload is cached.
 */
function wp2emmie_get_intake_options(): ?array
{
    $cached = get_transient('wp2emmie_intake_options');
    if ($cached !== false) {
        $cached = wp2emmie_normalize_intake_options($cached);
        if ($cached !== null) {
            return $cached;
        }
        delete_transient('wp2emmie_intake_options');
    }

    $emmie_origin = wp2emmie_emmie_origin();
    $api_token_encrypted = get_option('wp2emmie_api_token');

    if ($emmie_origin === '' || !$api_token_encrypted) {
        return null;
    }

    $encryption = new WP2Emmie_Data_Encryption;
    $api_token = $encryption->decrypt($api_token_encrypted);

    $response = wp_remote_get($emmie_origin . '/api/intake/options', [
        'headers' => [
            'X-API-KEY' => $api_token,
            'Accept' => 'application/json',
        ],
    ]);

    $code = wp_remote_retrieve_response_code($response);
    if ($code !== 200) {
        wp2emmie_log('Intake options from Emmie failed: HTTP ' . $code . ' (' . wp_remote_retrieve_response_message($response) . ')');
        return null;
    }

    $options = wp2emmie_normalize_intake_options(json_decode(wp_remote_retrieve_body($response), true));
    if ($options === null) {
        wp2emmie_log('Intake options from Emmie are unusable: no valid locations in the response');
        return null;
    }
    set_transient('wp2emmie_intake_options', $options, HOUR_IN_SECONDS);

    return $options;
}

/**
 * Whether the intake form takes Emmie's neutral base style: the plugin setting it shares with the booking form, unless
 * the shortcode says opmaak="basis" or opmaak="geen". Without it the theme styles the fields; the form only lays out
 * the address and shows its errors.
 *
 * @param array<string, string>|string $atts
 */
function wp2emmie_form_base_style(array|string $atts): bool
{
    $atts = shortcode_atts(['opmaak' => ''], $atts, 'wp2emmie_form');

    return $atts['opmaak'] === '' ? (bool) get_option('wp2emmie_booking_base_style') : $atts['opmaak'] === 'basis';
}

/**
 * A Dutch postal code as Emmie shows it ("1234 AB"), however the visitor typed it, or null when it cannot be one.
 */
function wp2emmie_normalize_zipcode(string $zipcode): ?string
{
    if (preg_match('/^\s*([1-9][0-9]{3})\s*([a-zA-Z]{2})\s*$/', $zipcode, $parts) !== 1) {
        return null;
    }

    return $parts[1] . ' ' . strtoupper($parts[2]);
}

/**
 * @param array<string, string>|string $atts
 */
function wp2emmie_render_form(array|string $atts = []): string
{
    $site_key = (string) get_option('wp2emmie_recaptcha_site_key');
    $token_valid = get_option('wp2emmie_token_is_valid');

    // If token is invalid or not set, disable form
    if (!$token_valid) {
        return '<div style="color: red; font-weight: bold;"> ' . esc_html__('The form is not available', 'emmie-connector') . '</div>';
    }

    wp_enqueue_style('wp2emmie-form');
    wp_enqueue_script('wp2emmie-form');
    if ($site_key !== '') {
        wp_enqueue_script('wp2emmie-recaptcha');
    }

    // A cached copy of this page would carry a nonce that has expired, and every visitor's submission would fail.
    // DONOTCACHEPAGE is the name page-caching plugins read, so it cannot carry this plugin's prefix.
    if (!\defined('DONOTCACHEPAGE')) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
        \define('DONOTCACHEPAGE', true);
    }

    // The page a sent intake redirects to. The parameter only picks this message; it sends and shows nothing else.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
    if (isset($_GET['wp2emmie']) && $_GET['wp2emmie'] === 'sent' && !isset($_POST['emmie_form_nonce'])) {
        return wp2emmie_render_sent();
    }

    // Usually wp2emmie_handle_submission() sent it already. This only detects a submission: wp2emmie_process_form()
    // verifies the nonce before it reads any field.
    $submission_result = wp2emmie_submission_result();
    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if ($submission_result === null && isset($_POST['emmie_form_nonce'])) {
        $submission_result = wp2emmie_submission_result(wp2emmie_process_form());
    }
    if ($submission_result !== null && $submission_result['success']) {
        return wp2emmie_render_sent();
    }

    // A submission does not need the options, so one posted from a form opened before Emmie stopped giving them
    // still goes through; only a form that cannot be filled is replaced.
    $options = wp2emmie_get_intake_options();
    if ($options === null) {
        return '<div class="wp2emmie-unavailable" role="alert">' . esc_html__('The form is temporarily unavailable. Please try again later.', 'emmie-connector') . '</div>';
    }

    $errors = $submission_result['errors'] ?? [];
    $values = $submission_result['values'] ?? [];
    $value = static fn(string $name): string => isset($values[$name]) ? (string) $values[$name] : '';
    $error_class = static fn(string $name): string => isset($errors[$name]) ? 'wp2emmie-field-error' : '';

    ob_start();
    if ($submission_result !== null) {
        // Above the form, and the form posts to this anchor, so the visitor lands on what went wrong.
        echo '<div id="wp2emmie-result" class="wp2emmie-result wp2emmie-result-error" role="alert"><p>' . esc_html($submission_result['message']) . '</p>';
        foreach ($submission_result['details'] as $detail) {
            echo '<p>' . esc_html($detail) . '</p>';
        }
        echo '</div>';
    }
    ?>
    <form method="post" id="emmie-form" action="#wp2emmie-result" enctype="multipart/form-data"<?php echo wp2emmie_form_base_style($atts) ? ' data-opmaak="basis"' : ''; ?>>
        <?php wp_nonce_field('emmie_form_action', 'emmie_form_nonce'); ?>

        <p class="wp2emmie-required-note"><?php esc_html_e('Fields marked * are required.', 'emmie-connector'); ?></p>

        <p>
            <label for="client_first_name" class="required"><?php esc_html_e('First name', 'emmie-connector'); ?></label><br>
            <input type="text" id="client_first_name" name="client_first_name" autocomplete="given-name" class="<?php echo esc_attr($error_class('client_first_name')); ?>" value="<?php echo esc_attr($value('client_first_name')); ?>" required>
            <?php if (isset($errors['client_first_name'])) { ?>
                <span class="wp2emmie-error-text"><?php echo esc_html((string) $errors['client_first_name']); ?></span>
            <?php } ?>
        </p>
        <br>

        <p>
            <label for="client_last_name" class="required"><?php esc_html_e('Last name', 'emmie-connector'); ?></label><br>
            <input type="text" id="client_last_name" name="client_last_name" autocomplete="family-name" class="<?php echo esc_attr($error_class('client_last_name')); ?>" value="<?php echo esc_attr($value('client_last_name')); ?>" required>
            <?php if (isset($errors['client_last_name'])) { ?>
                <span class="wp2emmie-error-text"><?php echo esc_html((string) $errors['client_last_name']); ?></span>
            <?php } ?>
        </p>
        <br>

        <p>
            <label for="client_email" class="required"><?php esc_html_e('Email address', 'emmie-connector'); ?></label><br>
            <input type="email" id="client_email" name="client_email" autocomplete="email" class="<?php echo esc_attr($error_class('client_email')); ?>" value="<?php echo esc_attr($value('client_email')); ?>" required>
            <?php if (isset($errors['client_email'])) { ?>
                <span class="wp2emmie-error-text"><?php echo esc_html((string) $errors['client_email']); ?></span>
            <?php } ?>
        </p>
        <br>

        <p>
            <label for="client_phone_number" class="required"><?php esc_html_e('Phone number', 'emmie-connector'); ?></label><br>
            <input type="tel" id="client_phone_number" name="client_phone_number" autocomplete="tel" class="<?php echo esc_attr($error_class('client_phone_number')); ?>" value="<?php echo esc_attr($value('client_phone_number')); ?>" required>
            <?php if (isset($errors['client_phone_number'])) { ?>
                <span class="wp2emmie-error-text"><?php echo esc_html((string) $errors['client_phone_number']); ?></span>
            <?php } ?>
        </p>
        <br>

        <!-- Address: postal code and house number first; street and city fill in from them (assets/js/form.js) -->
        <fieldset class="wp2emmie-address" id="wp2emmie-address">
            <legend><?php esc_html_e('Address', 'emmie-connector'); ?></legend>
            <div class="wp2emmie-address-row wp2emmie-address-lookup">
                <p class="wp2emmie-address-zipcode">
                    <label for="client_zipcode"><?php esc_html_e('Postal code', 'emmie-connector'); ?></label>
                    <input type="text" id="client_zipcode" name="client_zipcode" autocomplete="postal-code" autocapitalize="characters" spellcheck="false" maxlength="7" aria-describedby="wp2emmie-address-error" class="<?php echo esc_attr($error_class('client_zipcode')); ?>" value="<?php echo esc_attr($value('client_zipcode')); ?>" data-invalid-message="<?php esc_attr_e('Enter a postal code like 1234 AB.', 'emmie-connector'); ?>">
                </p>
                <p class="wp2emmie-address-number">
                    <label for="client_number"><?php esc_html_e('House number', 'emmie-connector'); ?></label>
                    <input type="text" id="client_number" name="client_number" inputmode="numeric" autocomplete="off" maxlength="8" aria-describedby="wp2emmie-address-error" class="<?php echo esc_attr($error_class('client_number')); ?>" value="<?php echo esc_attr($value('client_number')); ?>">
                </p>
                <p class="wp2emmie-address-addition">
                    <label for="client_number_addition"><?php esc_html_e('Addition', 'emmie-connector'); ?></label>
                    <input type="text" id="client_number_addition" name="client_number_addition" autocomplete="off" maxlength="10" value="<?php echo esc_attr($value('client_number_addition')); ?>">
                </p>
            </div>
            <span class="wp2emmie-error-text" id="wp2emmie-address-error" aria-live="polite"><?php echo esc_html((string) ($errors['client_zipcode'] ?? $errors['client_number'] ?? '')); ?></span>
            <div class="wp2emmie-address-row wp2emmie-address-place">
                <p class="wp2emmie-address-street">
                    <label for="client_street"><?php esc_html_e('Street', 'emmie-connector'); ?></label>
                    <input type="text" id="client_street" name="client_street" autocomplete="address-line1" value="<?php echo esc_attr($value('client_street')); ?>">
                </p>
                <p class="wp2emmie-address-city">
                    <label for="client_city"><?php esc_html_e('City', 'emmie-connector'); ?></label>
                    <input type="text" id="client_city" name="client_city" autocomplete="address-level2" value="<?php echo esc_attr($value('client_city')); ?>">
                </p>
            </div>
            <span class="wp2emmie-address-status" id="wp2emmie-address-status" aria-live="polite" data-not-found="<?php esc_attr_e('We cannot find this address. Fill in the street and city yourself.', 'emmie-connector'); ?>"></span>
        </fieldset>
        <br>

        <!-- Location dropdown -->
        <?php if (!empty($options['locations'])) { ?>
        <p>
            <label for="client_location_id" class="required"><?php esc_html_e('Which location are you interested in?', 'emmie-connector'); ?></label><br>
            <select id="client_location_id" name="client_location_id" required class="<?php echo esc_attr($error_class('client_location_id')); ?>">
                <option value=""><?php esc_html_e('Select a location', 'emmie-connector'); ?></option>
                <?php foreach ($options['locations'] as $location) { ?>
                    <option value="<?php echo esc_attr((string) $location['id']); ?>" <?php selected($value('client_location_id'), (string) $location['id']); ?>>
                        <?php echo esc_html((string) $location['name']); ?>
                    </option>
                <?php } ?>
            </select>
            <?php if (isset($errors['client_location_id'])) { ?>
                <span class="wp2emmie-error-text"><?php echo esc_html((string) $errors['client_location_id']); ?></span>
            <?php } ?>
        </p>
        <br>
        <?php } ?>

        <!-- Income situation dropdown -->
        <?php if (!empty($options['income_situations'])) { ?>
        <p>
            <label for="client_income_situation"><?php esc_html_e('Income situation', 'emmie-connector'); ?></label><br>
            <select id="client_income_situation" name="client_income_situation">
                <option value=""><?php esc_html_e('Select income situation', 'emmie-connector'); ?></option>
                <?php foreach ($options['income_situations'] as $situation) { ?>
                    <option value="<?php echo esc_attr((string) $situation['id']); ?>" <?php selected($value('client_income_situation'), (string) $situation['id']); ?>>
                        <?php echo esc_html((string) $situation['name']); ?>
                    </option>
                <?php } ?>
            </select>
        </p>
        <br>
        <?php } ?>

        <!-- Contact preference dropdown -->
        <?php if (!empty($options['contact_preferences'])) { ?>
        <p>
            <label for="client_contact_preference_id"><?php esc_html_e('Contact preference', 'emmie-connector'); ?></label><br>
            <select id="client_contact_preference_id" name="client_contact_preference_id">
                <option value=""><?php esc_html_e('Select contact preference', 'emmie-connector'); ?></option>
                <?php foreach ($options['contact_preferences'] as $preference) { ?>
                    <option value="<?php echo esc_attr((string) $preference['id']); ?>" <?php selected($value('client_contact_preference_id'), (string) $preference['id']); ?>>
                        <?php echo esc_html((string) $preference['name']); ?>
                    </option>
                <?php } ?>
            </select>
        </p>
        <br>
        <?php } ?>

        <!-- Contact person section (collapsible) -->
        <div class="wp2emmie-section">
            <p>
                <label>
                    <input type="checkbox" id="wp2emmie-has-contact" name="has_contact_person" <?php checked($value('has_contact_person'), '1'); ?>>
                    <?php esc_html_e('Add a parent, carer or referrer', 'emmie-connector'); ?>
                </label>
            </p>
            <div class="wp2emmie-contact-fields" id="wp2emmie-contact-fields">
                <p>
                    <label for="contact_first_name"><?php esc_html_e('Contact first name', 'emmie-connector'); ?></label><br>
                    <input type="text" id="contact_first_name" name="contact_first_name" autocomplete="off" value="<?php echo esc_attr($value('contact_first_name')); ?>">
                </p>
                <p>
                    <label for="contact_last_name"><?php esc_html_e('Contact last name', 'emmie-connector'); ?></label><br>
                    <input type="text" id="contact_last_name" name="contact_last_name" autocomplete="off" value="<?php echo esc_attr($value('contact_last_name')); ?>">
                </p>
                <p>
                    <label for="contact_organisation"><?php esc_html_e('Organisation', 'emmie-connector'); ?></label><br>
                    <input type="text" id="contact_organisation" name="contact_organisation" autocomplete="off" value="<?php echo esc_attr($value('contact_organisation')); ?>">
                </p>
                <p>
                    <label for="contact_email"><?php esc_html_e('Contact email', 'emmie-connector'); ?></label><br>
                    <input type="email" id="contact_email" name="contact_email" autocomplete="off" value="<?php echo esc_attr($value('contact_email')); ?>">
                </p>
                <p>
                    <label for="contact_phone_number"><?php esc_html_e('Contact phone number', 'emmie-connector'); ?></label><br>
                    <input type="tel" id="contact_phone_number" name="contact_phone_number" autocomplete="off" value="<?php echo esc_attr($value('contact_phone_number')); ?>">
                </p>
                <p>
                    <label>
                        <input type="checkbox" name="contact_may_contact_before_intake" value="1" <?php checked($value('contact_may_contact_before_intake'), '1'); ?>>
                        <?php esc_html_e('The organisation may contact this person before the first meeting', 'emmie-connector'); ?>
                    </label>
                </p>
            </div>
        </div>
        <br>

        <!-- Referral source dropdown -->
        <?php if (!empty($options['referral_sources'])) { ?>
        <p>
            <label for="client_referral_source"><?php esc_html_e('How did you find us?', 'emmie-connector'); ?></label><br>
            <select name="client_referral_source" id="client_referral_source">
                <option value=""><?php esc_html_e('Select an option', 'emmie-connector'); ?></option>
                <?php foreach ($options['referral_sources'] as $source) { ?>
                    <option value="<?php echo esc_attr((string) $source['name']); ?>" <?php selected($value('client_referral_source'), (string) $source['name']); ?>>
                        <?php echo esc_html((string) $source['name']); ?>
                    </option>
                <?php } ?>
            </select>
            <span class="wp2emmie-referral-other" id="wp2emmie-referral-other">
                <br>
                <input type="text" name="client_referral_source_other" placeholder="<?php esc_attr_e('Please specify', 'emmie-connector'); ?>" value="<?php echo esc_attr($value('client_referral_source_other')); ?>">
            </span>
        </p>
        <br>
        <?php } ?>

        <!-- File upload -->
        <p>
            <label for="documents"><?php esc_html_e('Documents', 'emmie-connector'); ?></label><br>
            <input type="file" id="documents" name="documents[]" multiple accept=".doc,.docx,.rtf,.xls,.xlsx,.txt,.jpg,.jpeg,.png,.pdf" class="<?php echo esc_attr($error_class('documents')); ?>">
            <small><?php esc_html_e('Allowed formats: doc, docx, rtf, xls, xlsx, txt, jpg, jpeg, png, pdf. Max 40MB per file.', 'emmie-connector'); ?></small>
            <?php if (isset($errors['documents'])) { ?>
                <span class="wp2emmie-error-text"><?php echo esc_html((string) $errors['documents']); ?></span>
            <?php } ?>
        </p>
        <br>

        <!-- Comment -->
        <p>
            <label for="client_comment"><?php esc_html_e('Remarks', 'emmie-connector'); ?></label><br>
            <textarea id="client_comment" name="client_comment" rows="4" cols="50" class="<?php echo esc_attr($error_class('client_comment')); ?>"><?php echo esc_textarea($value('client_comment')); ?></textarea>
            <?php if (isset($errors['client_comment'])) { ?>
                <span class="wp2emmie-error-text"><?php echo esc_html((string) $errors['client_comment']); ?></span>
            <?php } ?>
        </p>
        <br>

        <fieldset class="wp2emmie-privacy">
            <legend class="required"><?php esc_html_e('Personal data', 'emmie-connector'); ?></legend>
            <label>
                <input type="checkbox" name="privacy_checkbox" id="privacy_checkbox" required class="<?php echo esc_attr($error_class('privacy_checkbox')); ?>" <?php echo isset($errors['privacy_checkbox']) ? 'aria-invalid="true" aria-describedby="privacy_checkbox_error"' : ''; ?> <?php checked($value('privacy_checkbox'), '1'); ?>>
                <?php echo wp_kses(
                    \sprintf(
                        // translators: %s: the address of the privacy statement
                        __('By checking this box, you agree to the processing of your personal data according to the <a href="%s" target="_blank">privacy statement</a>', 'emmie-connector'),
                        esc_url(wp2emmie_privacy_policy_url()),
                    ),
                    ['a' => ['href' => true, 'target' => true]],
                ); ?>
            </label>
            <?php if (isset($errors['privacy_checkbox'])) { ?>
                <span class="wp2emmie-error-text" id="privacy_checkbox_error"><?php echo esc_html((string) $errors['privacy_checkbox']); ?></span>
            <?php } ?>
        </fieldset>
        <br>
        <?php if ($site_key !== '') { ?>
            <p>
                <button type="submit"
                    class="g-recaptcha"
                    data-sitekey="<?php echo esc_attr($site_key); ?>"
                    data-callback="wp2emmieRecaptchaSubmit"
                    data-action="submit"
                    data-sending-label="<?php esc_attr_e('Sending…', 'emmie-connector'); ?>">
                    <?php esc_html_e('Submit', 'emmie-connector'); ?>
                </button>
                <?php if (isset($errors['recaptcha'])) { ?>
                    <span class="wp2emmie-error-text"><?php echo esc_html((string) $errors['recaptcha']); ?></span>
                <?php } ?>
            </p>
        <?php } else { ?>
            <p>
                <button type="submit" data-sending-label="<?php esc_attr_e('Sending…', 'emmie-connector'); ?>"><?php esc_html_e('Submit', 'emmie-connector'); ?></button>
            </p>
        <?php } ?>
    </form>

<?php
    return (string) ob_get_clean();
}

/**
 * Checks the nonce, reads and validates the fields, and sends the intake to Emmie.
 *
 * @return array{success: bool, errors: array<string, string>, values: array<string, string>, message: string, details: list<string>}
 */
function wp2emmie_process_form(): array
{
    if (
        !isset($_POST['emmie_form_nonce'])
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['emmie_form_nonce'])), 'emmie_form_action')
    ) {
        return [
            'success' => false,
            'errors' => [],
            'values' => [],
            'message' => __('Security check failed. Please reload the page and try again.', 'emmie-connector'),
            'details' => [],
        ];
    }

    $has_contact = isset($_POST['has_contact_person']);
    $values = [
        'client_first_name' => isset($_POST['client_first_name']) ? sanitize_text_field(wp_unslash($_POST['client_first_name'])) : '',
        'client_last_name' => isset($_POST['client_last_name']) ? sanitize_text_field(wp_unslash($_POST['client_last_name'])) : '',
        'client_email' => isset($_POST['client_email']) ? sanitize_text_field(wp_unslash($_POST['client_email'])) : '',
        'client_phone_number' => isset($_POST['client_phone_number']) ? sanitize_text_field(wp_unslash($_POST['client_phone_number'])) : '',
        'client_comment' => isset($_POST['client_comment']) ? sanitize_textarea_field(wp_unslash($_POST['client_comment'])) : '',
        'client_location_id' => isset($_POST['client_location_id']) ? sanitize_text_field(wp_unslash($_POST['client_location_id'])) : '',
        'client_street' => isset($_POST['client_street']) ? sanitize_text_field(wp_unslash($_POST['client_street'])) : '',
        'client_number' => isset($_POST['client_number']) ? sanitize_text_field(wp_unslash($_POST['client_number'])) : '',
        'client_number_addition' => isset($_POST['client_number_addition']) ? sanitize_text_field(wp_unslash($_POST['client_number_addition'])) : '',
        'client_zipcode' => isset($_POST['client_zipcode']) ? sanitize_text_field(wp_unslash($_POST['client_zipcode'])) : '',
        'client_city' => isset($_POST['client_city']) ? sanitize_text_field(wp_unslash($_POST['client_city'])) : '',
        'client_income_situation' => isset($_POST['client_income_situation']) ? sanitize_text_field(wp_unslash($_POST['client_income_situation'])) : '',
        'client_contact_preference_id' => isset($_POST['client_contact_preference_id']) ? sanitize_text_field(wp_unslash($_POST['client_contact_preference_id'])) : '',
        'has_contact_person' => $has_contact ? '1' : '',
        'contact_first_name' => $has_contact && isset($_POST['contact_first_name']) ? sanitize_text_field(wp_unslash($_POST['contact_first_name'])) : '',
        'contact_last_name' => $has_contact && isset($_POST['contact_last_name']) ? sanitize_text_field(wp_unslash($_POST['contact_last_name'])) : '',
        'contact_organisation' => $has_contact && isset($_POST['contact_organisation']) ? sanitize_text_field(wp_unslash($_POST['contact_organisation'])) : '',
        'contact_email' => $has_contact && isset($_POST['contact_email']) ? sanitize_text_field(wp_unslash($_POST['contact_email'])) : '',
        'contact_phone_number' => $has_contact && isset($_POST['contact_phone_number']) ? sanitize_text_field(wp_unslash($_POST['contact_phone_number'])) : '',
        'contact_may_contact_before_intake' => $has_contact && isset($_POST['contact_may_contact_before_intake']) ? '1' : '',
        'client_referral_source' => isset($_POST['client_referral_source']) ? sanitize_text_field(wp_unslash($_POST['client_referral_source'])) : '',
        'client_referral_source_other' => isset($_POST['client_referral_source_other']) ? sanitize_text_field(wp_unslash($_POST['client_referral_source_other'])) : '',
        'privacy_checkbox' => isset($_POST['privacy_checkbox']) && sanitize_text_field(wp_unslash($_POST['privacy_checkbox'])) === 'on' ? '1' : '',
    ];

    $errors = [];
    if ($values['privacy_checkbox'] === '') {
        $errors['privacy_checkbox'] = __('You must agree to the processing of your personal data', 'emmie-connector');
    }
    if ($values['client_first_name'] === '') {
        $errors['client_first_name'] = __('First name is required', 'emmie-connector');
    }
    if ($values['client_last_name'] === '') {
        $errors['client_last_name'] = __('Last name is required', 'emmie-connector');
    }
    // The form refills with what the visitor typed; Emmie gets the address only in its sanitised form.
    $email = sanitize_email($values['client_email']);
    if ($email === '' || !is_email($email)) {
        $errors['client_email'] = __('Please enter a valid email address', 'emmie-connector');
    }
    if ($values['client_phone_number'] === '') {
        $errors['client_phone_number'] = __('Please enter a valid phone number', 'emmie-connector');
    }
    if ($values['client_zipcode'] !== '') {
        $zipcode = wp2emmie_normalize_zipcode($values['client_zipcode']);
        if ($zipcode === null) {
            $errors['client_zipcode'] = __('Enter a postal code like 1234 AB.', 'emmie-connector');
        } else {
            $values['client_zipcode'] = $zipcode;
        }
    }
    // Emmie takes the house number as a whole number. "31a" or "31-2" typed in one field splits into number and addition.
    if ($values['client_number'] !== '' && !ctype_digit($values['client_number'])) {
        if (preg_match('/^\s*([1-9][0-9]*)\s*-?\s*(\S.*)$/', $values['client_number'], $parts) === 1 && $values['client_number_addition'] === '') {
            $values['client_number'] = $parts[1];
            $values['client_number_addition'] = $parts[2];
        } else {
            $errors['client_number'] = __('Enter the house number in digits.', 'emmie-connector');
        }
    }
    if ($values['client_location_id'] === '') {
        $errors['client_location_id'] = __('Location is required', 'emmie-connector');
    }

    // Referral source — append to comment
    $comment = $values['client_comment'];
    $referral_source = $values['client_referral_source'];
    if ($referral_source === 'Anders' && $values['client_referral_source_other'] !== '') {
        $referral_source = $values['client_referral_source_other'];
    }
    if ($referral_source !== '') {
        $comment = __('How the visitor found us:', 'emmie-connector') . ' ' . $referral_source . "\n\n" . $comment;
    }

    $recaptcha_secret = (string) get_option('wp2emmie_recaptcha_secret_key');
    $recaptcha_response = isset($_POST['g-recaptcha-response']) ? sanitize_text_field(wp_unslash($_POST['g-recaptcha-response'])) : '';

    if ($recaptcha_secret !== '') {
        if ($recaptcha_response === '') {
            $errors['recaptcha'] = __('The spam check did not run. Please reload the page and try again.', 'emmie-connector');
        } else {
            $verify = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
                'body' => [
                    'secret' => $recaptcha_secret,
                    'response' => $recaptcha_response,
                    'remoteip' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '',
                ],
            ]);

            $body = json_decode(wp_remote_retrieve_body($verify), true);

            if (empty($body['success'])) {
                $errors['recaptcha'] = __('We could not confirm that you are not a robot. Please try again.', 'emmie-connector');
            }
        }
    }

    $documents = wp2emmie_check_uploaded_documents();
    if (\is_string($documents)) {
        $errors['documents'] = $documents;
        $documents = [];
    }

    if (!empty($errors)) {
        return [
            'success' => false,
            'errors' => $errors,
            'values' => $values,
            'message' => __('Please correct the marked fields and submit the form again.', 'emmie-connector'),
            'details' => [],
        ];
    }

    $emmie_origin = wp2emmie_emmie_origin();
    $api_token_encrypted = get_option('wp2emmie_api_token');

    if ($emmie_origin === '' || !$api_token_encrypted) {
        return [
            'success' => false,
            'errors' => [],
            'values' => $values,
            'message' => __('The form is not set up yet. Please contact the organisation.', 'emmie-connector'),
            'details' => [],
        ];
    }

    $encryption = new WP2Emmie_Data_Encryption;
    $api_token = $encryption->decrypt($api_token_encrypted);

    $api_endpoint = $emmie_origin . '/api/intake';

    // Build multipart body for file upload support
    $boundary = wp_generate_password(24, false);

    $fields = [
        'first_name' => $values['client_first_name'],
        'last_name' => $values['client_last_name'],
        'email' => $email,
        'phone_number' => $values['client_phone_number'],
        'comment' => $comment,
    ];

    // Add optional fields only if they have values
    $optional_fields = [
        'street' => 'client_street',
        'number' => 'client_number',
        'number_addition' => 'client_number_addition',
        'zipcode' => 'client_zipcode',
        'city' => 'client_city',
        'location_id' => 'client_location_id',
        'income_situation' => 'client_income_situation',
        'contact_preference_id' => 'client_contact_preference_id',
    ];
    foreach ($optional_fields as $field => $name) {
        if ($values[$name] !== '') {
            $fields[$field] = $values[$name];
        }
    }
    // Emmie keeps a postal code without the space the form shows.
    if (isset($fields['zipcode'])) {
        $fields['zipcode'] = str_replace(' ', '', $fields['zipcode']);
    }

    // Contact person fields
    if ($has_contact && $values['contact_first_name'] !== '' && $values['contact_last_name'] !== '') {
        $fields['contact_first_name'] = $values['contact_first_name'];
        $fields['contact_last_name'] = $values['contact_last_name'];
        $contact_email = sanitize_email($values['contact_email']);
        if ($contact_email !== '') {
            $fields['contact_email'] = $contact_email;
        }
        foreach (['contact_organisation', 'contact_phone_number'] as $name) {
            if ($values[$name] !== '') {
                $fields[$name] = $values[$name];
            }
        }
        if ($values['contact_may_contact_before_intake'] !== '') {
            $fields['contact_may_contact_before_intake'] = '1';
        }
    }

    $body = '';
    foreach ($fields as $name => $value) {
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Disposition: form-data; name=\"{$name}\"\r\n\r\n";
        $body .= "{$value}\r\n";
    }

    foreach ($documents as $document) {
        // The temporary upload on this server, not a URL. Read here, straight into the body, so no file is held twice.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $content = file_get_contents($document['tmp_name']);
        if ($content === false) {
            return [
                'success' => false,
                'errors' => ['documents' => __('One of your documents could not be uploaded. Please attach it again.', 'emmie-connector')],
                'values' => $values,
                'message' => __('Please correct the marked fields and submit the form again.', 'emmie-connector'),
                'details' => [],
            ];
        }
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Disposition: form-data; name=\"documents[]\"; filename=\"{$document['filename']}\"\r\n";
        $body .= "Content-Type: {$document['mime']}\r\n\r\n";
        $body .= $content . "\r\n";
    }

    $body .= "--{$boundary}--\r\n";

    $response = wp_remote_post($api_endpoint, [
        'headers' => [
            'X-API-KEY' => $api_token,
            'Accept' => 'application/json',
            'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
        ],
        'body' => $body,
        'timeout' => 30,
    ]);

    $code = (int) wp_remote_retrieve_response_code($response);

    // A connection that failed has no status code, and must not read as sent.
    if (is_wp_error($response) || $code < 200 || $code >= 300) {
        $decoded = json_decode(wp_remote_retrieve_body($response), true);

        $details = [];
        foreach (\is_array($decoded) && \is_array($decoded['errors'] ?? null) ? $decoded['errors'] : [] as $property_error) {
            $details[] = (string) (\is_array($property_error) ? ($property_error[0] ?? '') : $property_error);
        }

        wp2emmie_log('Intake to Emmie failed: HTTP ' . $code . ' (' . wp_remote_retrieve_response_message($response) . ')');

        return [
            'success' => false,
            'errors' => [],
            'values' => $values,
            'message' => __('Submission failed:', 'emmie-connector'),
            'details' => $details,
        ];
    }

    return [
        'success' => true,
        'errors' => [],
        'values' => [],
        'message' => __('Thank you! Your information has been submitted.', 'emmie-connector'),
        'details' => [],
    ];
}

/**
 * Checks the files posted as documents[] without reading them. An empty file input posts one entry with UPLOAD_ERR_NO_FILE, which is
 * skipped; any other failure rejects the whole submission, so an intake never reaches Emmie without a file the
 * visitor attached.
 *
 * @return list<array{tmp_name: string, filename: string, mime: string}>|string The documents, or the error to show.
 */
function wp2emmie_check_uploaded_documents(): array|string
{
    // Only called from wp2emmie_process_form(), after its nonce check.
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    $document_count = isset($_FILES['documents']['error']) && \is_array($_FILES['documents']['error']) ? \count($_FILES['documents']['error']) : 0;
    $documents = [];
    for ($i = 0; $i < $document_count; $i++) {
        $error = isset($_FILES['documents']['error'][$i]) ? (int) $_FILES['documents']['error'][$i] : \UPLOAD_ERR_NO_FILE;
        if ($error === \UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error === \UPLOAD_ERR_INI_SIZE || $error === \UPLOAD_ERR_FORM_SIZE) {
            return __('One of your documents is too large. Please remove it or attach a smaller file.', 'emmie-connector');
        }
        if (
            $error !== \UPLOAD_ERR_OK
            || !isset($_FILES['documents']['tmp_name'][$i], $_FILES['documents']['name'][$i], $_FILES['documents']['type'][$i])
        ) {
            return __('One of your documents could not be uploaded. Please attach it again.', 'emmie-connector');
        }
        // A path PHP chose for the upload; is_uploaded_file() is its check, no sanitising applies.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $tmp_name = (string) $_FILES['documents']['tmp_name'][$i];
        if (!is_uploaded_file($tmp_name) || !is_readable($tmp_name)) {
            return __('One of your documents could not be uploaded. Please attach it again.', 'emmie-connector');
        }
        $documents[] = [
            'tmp_name' => $tmp_name,
            'filename' => sanitize_file_name(wp_unslash($_FILES['documents']['name'][$i])),
            'mime' => sanitize_mime_type(wp_unslash($_FILES['documents']['type'][$i])),
        ];
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    return $documents;
}
