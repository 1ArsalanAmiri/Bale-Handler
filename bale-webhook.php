<?php
/*
Webhook Handler for Mirmohammad.ir
*/

$wp_load_path = dirname(__FILE__);
while (!file_exists($wp_load_path . '/wp-load.php')) {
    $wp_load_path = dirname($wp_load_path);
    if ($wp_load_path == '/' || $wp_load_path == '\\') die('Error: WP Core not found.');
}
require_once($wp_load_path . '/wp-load.php');

$settings = get_option('bale_orders_settings', array());
$secret_in_db = isset($settings['webhook_secret']) ? $settings['webhook_secret'] : 'BALE_SECRET_2025';

$secret_get = $_GET['secret'] ?? '';
if ($secret_get !== $secret_in_db) {
    header("HTTP/1.1 403 Forbidden");
    exit('Access Denied: Invalid Secret');
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);
if (!$data) exit;

$callback_query = $data['callback_query'] ?? null;
if (!$callback_query) exit;

$callback_data = $callback_query['data'] ?? '';
$chat_id       = $callback_query['message']['chat']['id'] ?? '';
$message_id    = $callback_query['message']['message_id'] ?? '';
$from_name     = $callback_query['from']['first_name'] ?? 'ادمین';

if (!$callback_data || !$chat_id || !$message_id) exit;

$parts = explode('_', $callback_data);
$action = $parts[0] ?? '';
$order_id = $parts[1] ?? '';

$token = $settings['bot_token'] ?? '';
if (!$token) exit;

$text = '';
if ($action === 'sold') {
    $raw_text = $settings['positive_text'] ?? 'سفارش فروخته شد.';
    $text = str_replace('{name}', $from_name, $raw_text);
    
    if(function_exists('wc_get_order') && !empty($order_id)){
        $order = wc_get_order($order_id);
        if($order) {
            $order->update_status('completed', 'تایید شده از طریق ربات بله توسط ' . $from_name);
            $text .= "\n(وضعیت در سایت به تکمیل شده تغییر یافت)";
        }
    }

} elseif ($action === 'cancel') {
    $raw_text = $settings['negative_text'] ?? 'سفارش لغو شد.';
    $text = str_replace('{name}', $from_name, $raw_text);
    
    if(function_exists('wc_get_order') && !empty($order_id)){
        $order = wc_get_order($order_id);
        if($order) {
            $order->update_status('cancelled', 'لغو شده از طریق ربات بله توسط ' . $from_name);
             $text .= "\n(وضعیت در سایت به لغو شده تغییر یافت)";
        }
    }
} else {
    exit;
}

wp_remote_post("https://tapi.bale.ai/bot{$token}/editMessageText", array(
    'body' => json_encode(array(
        'chat_id' => $chat_id,
        'message_id' => $message_id,
        'text' => $text,
        'parse_mode' => 'Markdown'
    )),
    'headers' => ['Content-Type' => 'application/json']
));
