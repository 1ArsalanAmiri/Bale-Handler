<?php
/*
Plugin Name: Bale Orders Pro
Description: ارسال فرم‌های المنتور و سفارشات ووکامرس به بله
Version: 2.9.4 Final
Author: Arsalan Amiri
*/

if (!defined('ABSPATH')) exit;

function bale_get_user_ip() {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function bale_validate_iranian_phone($phone) {
    if (empty($phone)) return false;

    $persian = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    $arabic  = ['٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
    $english = ['0','1','2','3','4','5','6','7','8','9'];

    $phone = str_replace($persian, $english, $phone);
    $phone = str_replace($arabic,  $english, $phone);
    $phone = preg_replace('/[^0-9]/', '', $phone);

    if (substr($phone, 0, 3) === '989') {
        $phone = '0' . substr($phone, 3);
    } elseif (substr($phone, 0, 1) === '9') {
        $phone = '0' . $phone;
    }

    return preg_match('/^09\d{9}$/', $phone) ? $phone : false;
}

function bale_find_urls_deep($data) {
    $urls = [];

    if (is_string($data) && strpos($data, 'http') === 0) {
        $urls[] = $data;
    } elseif (is_array($data)) {
        foreach ($data as $value) {
            $urls = array_merge($urls, bale_find_urls_deep($value));
        }
    }

    return $urls;
}


function bale_default_settings() {
    return [
        'bot_token' => '',
        'chat_ids'  => '',
    ];
}

function bale_get_settings() {
    return wp_parse_args(get_option('bale_orders_settings', []), bale_default_settings());
}

add_action('admin_menu', function () {
    add_options_page(
        'تنظیمات بله',
        'Bale Orders',
        'manage_options',
        'bale-orders-settings',
        'bale_settings_page'
    );
});

function bale_settings_page() {
    if (!current_user_can('manage_options')) return;

    if (isset($_POST['save']) && check_admin_referer('bale_save')) {
        update_option('bale_orders_settings', [
            'bot_token' => sanitize_text_field($_POST['bot_token']),
            'chat_ids'  => sanitize_text_field($_POST['chat_ids']),
        ]);
        echo '<div class="updated"><p>ذخیره شد.</p></div>';
    }

    $s = bale_get_settings();
    ?>
    <div class="wrap">
        <h1>Bale Orders</h1>
        <form method="post">
            <?php wp_nonce_field('bale_save'); ?>
            <table class="form-table">
                <tr>
                    <th>Bot Token</th>
                    <td>
                        <input type="text" class="regular-text" name="bot_token"
                               value="<?php echo esc_attr($s['bot_token']); ?>">
                    </td>
                </tr>
                <tr>
                    <th>Chat IDs</th>
                    <td>
                        <input type="text" class="regular-text" name="chat_ids"
                               value="<?php echo esc_attr($s['chat_ids']); ?>">
                    </td>
                </tr>
            </table>
            <p><button class="button-primary" name="save">ذخیره</button></p>
        </form>
    </div>
    <?php
}


function bale_send_message_async($token, $chat_id, $text) {
    wp_remote_post(
        "https://tapi.bale.ai/bot{$token}/sendMessage",
        [
            'body' => [
                'chat_id' => $chat_id,
                'text'    => $text,
            ],
            'blocking' => false,
            'timeout'  => 5,
        ]
    );
}


add_action('elementor_pro/forms/new_record', function ($record, $handler) {

    $settings = bale_get_settings();
    if (empty($settings['bot_token'])) return;

    $form_id   = intval($record->get_form_settings('form_id'));
    $fields    = [];

    foreach ($record->get('fields') as $k => $v) {
        $fields[$k] = $v['value'];
    }

    $files = $record->get('files');


if ($form_id === 3912) {

    $phone = bale_validate_iranian_phone($fields['phone_number'] ?? '');
    if (!$phone) {
        $handler->add_error_message('شماره موبایل نامعتبر است.');
        return;
    }

    $urls = bale_find_urls_deep($files);
    $urls = array_filter(array_unique($urls), fn($u) => strpos($u, 'http') === 0);

    $resume = '📄 رزومه: ندارد';
    if ($urls) {
        $resume = "📄 رزومه:\n" . esc_url_raw(reset($urls));
    }

    $msg =
        "📩 فرم استخدامی جدید\n\n" .
        "👤 نام و نام خانوادگی: " . ($fields['name'] ?? '-') . "\n" .
        "📞 شماره تماس: {$phone}\n" .
        "⚧ جنسیت: " . ($fields['field_f9f28ac'] ?? '-') . "\n" .
        "🎂 سال تولد: " . ($fields['field_19c3e6e'] ?? '-') . "\n" .
        "🏢 واحد شغلی مورد نظر: " . ($fields['field_074ddbe'] ?? '-') . "\n" .
        "🏠 محل سکونت: " . ($fields['field_396d975'] ?? '-') . "\n\n" .
        $resume;

    foreach (['944956523','1735815689','834212908','362571424','858065393'] as $cid) {
        bale_send_message_async($settings['bot_token'], $cid, $msg);
    }

    $handler->add_success_message('ارسال شد.');
}

    if ($form_id === 3911) {

        $phone = bale_validate_iranian_phone($fields['phone_number'] ?? '');
        if (!$phone) {
            $handler->add_error_message('شماره نامعتبر است.');
            return;
        }

        $msg =
            "📩 درخواست مشاوره\n\n" .
            "👤 نام: " . ($fields['name'] ?? '-') . "\n" .
            "📞 تلفن: {$phone}\n" .
            "💬 پیام:\n" . ($fields['message'] ?? '—');

        foreach (['763568210','858065393','362571424','1735815689'] as $cid) {
            bale_send_message_async($settings['bot_token'], $cid, $msg);
        }

        $handler->add_success_message('ثبت شد.');
    }

}, 10, 2);


add_action('woocommerce_order_status_processing', 'bale_send_wc_order');
add_action('woocommerce_order_status_completed', 'bale_send_wc_order');

function bale_send_wc_order($order_id) {

    if (!$order_id) return;
    if (get_post_meta($order_id, '_bale_sent', true)) return;

    $settings = bale_get_settings();
    if (empty($settings['bot_token']) || empty($settings['chat_ids'])) return;

    $order = wc_get_order($order_id);
    if (!$order) return;

    $phone = bale_validate_iranian_phone($order->get_billing_phone()) ?: '-';

    $products = [];
    foreach ($order->get_items() as $item) {
        $products[] = $item->get_name() . ' × ' . $item->get_quantity();
    }

    $msg =
        "📦 سفارش جدید\n\n" .
        "👤 نام: " . trim($order->get_billing_first_name().' '.$order->get_billing_last_name()) . "\n" .
        "📞 تلفن: {$phone}\n" .
        "🏠 آدرس:\n" .
        $order->get_billing_state().' - '.$order->get_billing_city()."\n".
        $order->get_billing_address_1().' '.$order->get_billing_address_2()."\n".
        "کدپستی: ".$order->get_billing_postcode()."\n\n" .
        "🛒 محصولات:\n- " . implode("\n- ", $products) . "\n\n" .
        "💰 مبلغ: " . number_format($order->get_total()) . " تومان\n" .
        "🆔 سفارش: #" . $order->get_order_number() . "\n" .
        "🔗 " . admin_url("post.php?post={$order_id}&action=edit");

    $sent = false;
    foreach (array_map('trim', explode(',', $settings['chat_ids'])) as $cid) {

        $res = wp_remote_post(
            "https://tapi.bale.ai/bot{$settings['bot_token']}/sendMessage",
            [
                'body' => [
                    'chat_id' => $cid,
                    'text'    => $msg,
                ],
                'timeout'  => 30,
                'blocking' => true,
            ]
        );

        if (!is_wp_error($res) && wp_remote_retrieve_response_code($res) == 200) {
            $sent = true;
        } else {
            error_log('[BALE WC ERROR] Order '.$order_id.' → '.print_r($res, true));
        }
    }

    if ($sent) {
        update_post_meta($order_id, '_bale_sent', time());
    }
}