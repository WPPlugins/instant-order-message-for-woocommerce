<?php
/**
 * Plugin Name:       Instant Order Message for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/instant-order-message-for-woocommerce/
 * Description:       Sends a WhatsApp notification with full order details when a customer places a WooCommerce order, using the official Meta WhatsApp Cloud API.
 * Version:           1.1.2
 * Author:            Khan
 * License:           GPL-2.0-or-later
 * Text Domain:       instant-order-message-for-woocommerce
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * Requires Plugins:  woocommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WAON_Plugin
{
    private const OPTION = 'waon_settings';
    private const LAST_RESULT = 'waon_last_result';

    public static function init(): void
    {
        add_action('admin_menu', [self::class, 'admin_menu']);
        add_action('init', [self::class, 'chat_redirect']);
        add_action('admin_init', [self::class, 'register_settings']);
        add_action('admin_post_waon_test', [self::class, 'handle_test']);
        add_action('admin_notices', [self::class, 'admin_notices']);

        // Classic checkout and WooCommerce Blocks / Store API checkout.
        add_action('woocommerce_checkout_order_processed', [self::class, 'on_new_order'], 20, 1);
        add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'on_store_api_order'], 20, 1);

        // Manual resend from the order screen: Order actions > Resend WhatsApp notification.
        add_filter('woocommerce_order_actions', [self::class, 'order_actions']);
        add_action('woocommerce_order_action_waon_resend', [self::class, 'resend_order']);
    }

    public static function chat_redirect(): void
    {
        if (empty($_GET['waon_chat'])) {
            return;
        }
        $digits = self::normalize_phone((string) wp_unslash($_GET['waon_chat']));
        if ($digits) {
            wp_redirect('https://wa.me/' . $digits, 302);
            exit;
        }
    }

    private static function defaults(): array
    {
        return [
            'enabled' => '1',
            'admin_number' => '',
            'phone_number_id' => '',
            'access_token' => '',
            'template_name' => 'new_order_alert',
            'template_language' => 'en_US',
            'send_customer' => '',
            'chat_button' => '',
            'customer_template_name' => 'order_confirmation',
        ];
    }

    private static function settings(): array
    {
        $saved = get_option(self::OPTION, []);
        return array_merge(self::defaults(), is_array($saved) ? $saved : []);
    }

    public static function admin_notices(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        if (!class_exists('WooCommerce')) {
            echo '<div class="notice notice-error"><p><strong>Instant Order Message:</strong> WooCommerce must be installed and active.</p></div>';
            return;
        }
        $s = self::settings();
        if ($s['enabled'] === '1' && (empty($s['phone_number_id']) || empty($s['access_token']))) {
            echo '<div class="notice notice-warning"><p><strong>Instant Order Message is not connected yet.</strong> Add the Meta Phone Number ID and access token in WooCommerce &gt; Instant Order Message.</p></div>';
        }
    }

    public static function admin_menu(): void
    {
        add_submenu_page(
            'woocommerce',
            'Instant Order Message',
            'Instant Order Message',
            'manage_woocommerce',
            'waon-settings',
            [self::class, 'settings_page']
        );
    }

    public static function register_settings(): void
    {
        register_setting('waon_settings_group', self::OPTION, [
            'type' => 'array',
            'sanitize_callback' => [self::class, 'sanitize_settings'],
            'default' => self::defaults(),
        ]);
    }

    public static function sanitize_settings($input): array
    {
        $old = self::settings();
        $input = is_array($input) ? $input : [];

        $token = isset($input['access_token']) ? trim((string) $input['access_token']) : '';
        if ($token === '') {
            $token = $old['access_token']; // Keep the saved token when the field is left blank.
        }

        return [
            'enabled' => !empty($input['enabled']) ? '1' : '',
            'admin_number' => self::normalize_phone((string) ($input['admin_number'] ?? '')),
            'phone_number_id' => preg_replace('/[^0-9]/', '', (string) ($input['phone_number_id'] ?? '')),
            'access_token' => $token,
            'template_name' => sanitize_key((string) ($input['template_name'] ?? 'new_order_alert')),
            'template_language' => sanitize_text_field((string) ($input['template_language'] ?? 'en_US')),
            'send_customer' => !empty($input['send_customer']) ? '1' : '',
            'chat_button' => !empty($input['chat_button']) ? '1' : '',
            'customer_template_name' => sanitize_key((string) ($input['customer_template_name'] ?? 'order_confirmation')),
        ];
    }

    public static function settings_page(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $s = self::settings();
        $last = get_option(self::LAST_RESULT, '');
        ?>
        <div class="wrap">
            <h1>Instant Order Message</h1>
            <p>When a customer places an order, this plugin sends the order details to your WhatsApp through the official Meta WhatsApp Cloud API.</p>

            <?php if (!empty($_GET['waon_test'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                <div class="notice notice-<?php echo sanitize_key(wp_unslash($_GET['waon_test'])) === 'ok' ? 'success' : 'error'; ?> is-dismissible">
                    <p><?php echo esc_html($last ?: 'Test finished.'); ?></p>
                </div>
            <?php elseif ($last) : ?>
                <p><strong>Last result:</strong> <?php echo esc_html($last); ?></p>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php settings_fields('waon_settings_group'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">Enable alerts</th>
                        <td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[enabled]" value="1" <?php checked($s['enabled'], '1'); ?>> Send a WhatsApp message for every new order</label></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="waon_admin_number">Your WhatsApp number (receiver)</label></th>
                        <td>
                            <input id="waon_admin_number" class="regular-text" type="text" name="<?php echo esc_attr(self::OPTION); ?>[admin_number]" value="<?php echo esc_attr($s['admin_number']); ?>">
                            <p class="description">Country code + number, digits only. Example: 971500000000. This is the phone that receives the alert.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="waon_phone_number_id">Meta Phone Number ID (sender)</label></th>
                        <td>
                            <input id="waon_phone_number_id" class="regular-text" type="text" name="<?php echo esc_attr(self::OPTION); ?>[phone_number_id]" value="<?php echo esc_attr($s['phone_number_id']); ?>">
                            <p class="description">From Meta for Developers &gt; your app &gt; WhatsApp &gt; API Setup. This is not the phone number itself.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="waon_access_token">Meta access token</label></th>
                        <td>
                            <input id="waon_access_token" class="regular-text" type="password" autocomplete="new-password" name="<?php echo esc_attr(self::OPTION); ?>[access_token]" value="" placeholder="<?php echo $s['access_token'] ? 'Saved — leave blank to keep it' : 'Paste permanent system user token'; ?>">
                            <p class="description">Use a permanent System User token, not the temporary 24-hour token.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="waon_template_name">Admin template name</label></th>
                        <td>
                            <input id="waon_template_name" class="regular-text" type="text" name="<?php echo esc_attr(self::OPTION); ?>[template_name]" value="<?php echo esc_attr($s['template_name']); ?>">
                            <p class="description">Approved Utility template with 7 variables: order, customer, phone, items, total, payment, address. See the plugin readme for the exact template text.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="waon_template_language">Template language</label></th>
                        <td><input id="waon_template_language" class="regular-text" type="text" name="<?php echo esc_attr(self::OPTION); ?>[template_language]" value="<?php echo esc_attr($s['template_language']); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row">Chat buyer button</th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[chat_button]" value="1" <?php checked($s['chat_button'], '1'); ?>> Add a "Chat buyer" button that opens the buyer's WhatsApp</label>
                            <p class="description">Turn this on only when your approved admin template has a URL button: your-site.com/?waon_chat={{1}} (example template: new_order_alert_chat). Meta blocks direct wa.me buttons, so the plugin redirects this link to the buyer WhatsApp chat.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Customer confirmation</th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[send_customer]" value="1" <?php checked($s['send_customer'], '1'); ?>> Also send a confirmation to the customer</label>
                            <p class="description">Needs its own approved template with 4 variables: customer name, order, items, total.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="waon_customer_template">Customer template name</label></th>
                        <td><input id="waon_customer_template" class="regular-text" type="text" name="<?php echo esc_attr(self::OPTION); ?>[customer_template_name]" value="<?php echo esc_attr($s['customer_template_name']); ?>"></td>
                    </tr>
                </table>
                <?php submit_button('Save settings'); ?>
            </form>

            <hr>
            <h2>Send a test message</h2>
            <p>Sends sample order details to your receiver number using the saved settings.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="waon_test">
                <?php wp_nonce_field('waon_test'); ?>
                <?php submit_button('Send test WhatsApp message', 'secondary'); ?>
            </form>

            <hr>
            <h2>Important: two numbers</h2>
            <p><strong>Sender:</strong> the business number connected to Meta WhatsApp Cloud API. Once a number is registered to the Cloud API, it stops working in the normal WhatsApp phone app.</p>
            <p><strong>Receiver:</strong> your personal WhatsApp number above, where the alert arrives. Use Meta's test number or a second SIM as the sender first. Do not register your main number until you are sure.</p>
        </div>
        <?php
    }

    public static function handle_test(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Not allowed.');
        }
        check_admin_referer('waon_test');

        $s = self::settings();
        $result = self::send_template($s['admin_number'], $s['template_name'], [
            'TEST-1001',
            'Test Customer',
            $s['admin_number'],
            'Elf Bar BC10000 - Abu Dhabi Sunset x 2',
            'AED 100.00',
            'Cash on delivery',
            'Dubai Marina, Dubai',
        ], $s['chat_button'] === '1' ? $s['admin_number'] : '');

        update_option(self::LAST_RESULT, is_wp_error($result)
            ? 'Test failed: ' . $result->get_error_message()
            : 'Test message sent to ' . $s['admin_number'] . ' at ' . current_time('mysql') . '.');

        wp_safe_redirect(add_query_arg(
            ['page' => 'waon-settings', 'waon_test' => is_wp_error($result) ? 'fail' : 'ok'],
            admin_url('admin.php')
        ));
        exit;
    }

    public static function on_new_order($order_id): void
    {
        $order = wc_get_order($order_id);
        if ($order) {
            self::notify_order($order, false);
        }
    }

    public static function on_store_api_order($order): void
    {
        if ($order instanceof WC_Order) {
            self::notify_order($order, false);
        }
    }

    public static function order_actions(array $actions): array
    {
        $actions['waon_resend'] = 'Resend WhatsApp notification';
        return $actions;
    }

    public static function resend_order($order): void
    {
        if ($order instanceof WC_Order) {
            self::notify_order($order, true);
        }
    }

    private static function notify_order(WC_Order $order, bool $force): void
    {
        $s = self::settings();
        if ($s['enabled'] !== '1') {
            return;
        }
        if (!$force && $order->get_meta('_waon_admin_sent')) {
            return; // Already sent for this order; prevents duplicates from multiple checkout hooks.
        }

        $items = self::items_text($order);
        $total = $order->get_currency() . ' ' . number_format((float) $order->get_total(), 2);
        $customer_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        $address = self::address_text($order);

        $result = self::send_template($s['admin_number'], $s['template_name'], [
            (string) $order->get_order_number(),
            $customer_name ?: 'Customer',
            self::customer_phone($order) ?: '-',
            $items,
            $total,
            $order->get_payment_method_title() ?: '-',
            $address ?: '-',
        ], $s['chat_button'] === '1' ? self::customer_phone($order) : '');

        if (is_wp_error($result)) {
            $message = 'WhatsApp admin alert failed: ' . $result->get_error_message();
            $order->add_order_note($message);
            update_option(self::LAST_RESULT, $message . ' Order #' . $order->get_order_number() . ', ' . current_time('mysql') . '.');
            return;
        }

        $order->update_meta_data('_waon_admin_sent', current_time('mysql'));
        $order->save();
        $order->add_order_note('WhatsApp admin alert sent to ' . $s['admin_number'] . '.');
        update_option(self::LAST_RESULT, 'Alert sent for order #' . $order->get_order_number() . ' at ' . current_time('mysql') . '.');

        if ($s['send_customer'] === '1' && !empty($s['customer_template_name'])) {
            $customer_phone = self::normalize_phone($order->get_billing_phone());
            if ($customer_phone) {
                $customer_result = self::send_template($customer_phone, $s['customer_template_name'], [
                    $customer_name ?: 'Customer',
                    (string) $order->get_order_number(),
                    $items,
                    $total,
                ]);
                $order->add_order_note(is_wp_error($customer_result)
                    ? 'WhatsApp customer confirmation failed: ' . $customer_result->get_error_message()
                    : 'WhatsApp customer confirmation sent.');
            }
        }
    }

    private static function items_text(WC_Order $order): string
    {
        $parts = [];
        foreach ($order->get_items() as $item) {
            $parts[] = $item->get_name() . ' x ' . $item->get_quantity();
        }
        return $parts ? implode(' | ', $parts) : '-';
    }

    private static function address_text(WC_Order $order): string
    {
        $formatted = $order->get_formatted_shipping_address() ?: $order->get_formatted_billing_address();
        $text = wp_strip_all_tags(str_replace(['<br/>', '<br />', '<br>'], ', ', (string) $formatted));
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    private static function customer_phone(WC_Order $order): string
    {
        $digits = self::normalize_phone($order->get_billing_phone());
        $country = strtoupper((string) $order->get_billing_country());
        if ($country === 'AE' && strpos($digits, '0') === 0) {
            $digits = '971' . substr($digits, 1);
        } elseif ($country === 'BD' && strpos($digits, '0') === 0) {
            $digits = '880' . substr($digits, 1);
        }
        return $digits;
    }

    private static function normalize_phone(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        }
        return $digits;
    }

    private static function clean_parameter(string $value): string
    {
        // WhatsApp template parameters cannot contain newlines, tabs, or long runs of spaces.
        $value = str_replace(["\r", "\n", "\t"], ' ', $value);
        $value = preg_replace('/ {5,}/', '    ', $value);
        $value = trim($value);
        return $value !== '' ? $value : '-';
    }

    /**
     * @return true|WP_Error
     */
    private static function send_template(string $to, string $template_name, array $parameters, string $chat_phone = '')
    {
        $s = self::settings();
        $to = self::normalize_phone($to);

        if (!$to) {
            return new WP_Error('waon_no_receiver', 'Receiver WhatsApp number is empty.');
        }
        if (empty($s['phone_number_id']) || empty($s['access_token'])) {
            return new WP_Error('waon_not_connected', 'Meta Phone Number ID or access token is missing in WooCommerce > Instant Order Message.');
        }
        if (empty($template_name)) {
            return new WP_Error('waon_no_template', 'Template name is empty.');
        }

        $components = [
            [
                'type' => 'body',
                'parameters' => array_map(static function ($value) {
                    return ['type' => 'text', 'text' => self::clean_parameter((string) $value)];
                }, $parameters),
            ],
        ];
        $chat_phone = self::normalize_phone($chat_phone);
        if ($chat_phone) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => [['type' => 'text', 'text' => $chat_phone]],
            ];
        }

        $body = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $template_name,
                'language' => ['code' => $s['template_language'] ?: 'en_US'],
                'components' => $components,
            ],
        ];

        $response = wp_remote_post(
            'https://graph.facebook.com/v21.0/' . rawurlencode($s['phone_number_id']) . '/messages',
            [
                'timeout' => 20,
                'headers' => [
                    'Authorization' => 'Bearer ' . $s['access_token'],
                    'Content-Type' => 'application/json',
                ],
                'body' => wp_json_encode($body),
            ]
        );

        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300) {
            $error = $data['error']['message'] ?? ('Meta API returned HTTP ' . $code . '.');
            return new WP_Error('waon_meta_error', $error);
        }

        return true;
    }
}

WAON_Plugin::init();
