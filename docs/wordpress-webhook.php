<?php
/**
 * WordPress Webhook — On-Demand Revalidation for Next.js ISR
 *
 * Place this file in your WordPress theme (e.g. /wp-content/themes/your-theme/webhook.php)
 * OR include its contents in your theme's functions.php.
 *
 * Environment variables (set in wp-config.php or via a .env loader):
 *   REVALIDATION_SECRET  — shared secret matching next.config env
 *   NEXTJS_SITE_URL      — base URL of the Next.js app (e.g. https://sigmataxpro.com)
 *
 * Usage:
 *   1. Save this snippet in your theme.
 *   2. Set REVALIDATION_SECRET and NEXTJS_SITE_URL in wp-config.php.
 *   3. The webhook fires automatically on save_post, publish_post,
 *      and WooCommerce product updates (if WC is active).
 */

add_action('save_post', function ($post_id, $post, $update) {
  if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
  if ($post->post_type === 'revision') return;

  $secret = defined('REVALIDATION_SECRET') ? REVALIDATION_SECRET : (getenv('REVALIDATION_SECRET') ?: '');
  $site_url = defined('NEXTJS_SITE_URL') ? NEXTJS_SITE_URL : (getenv('NEXTJS_SITE_URL') ?: '');
  if (!$secret || !$site_url) return;

  $timestamp = round(microtime(true) * 1000);
  $body = [
    'secret'    => $secret,
    'timestamp' => $timestamp,
  ];

  switch ($post->post_type) {
    case 'post':
      $body['type'] = 'post';
      $body['slug'] = $post->post_slug ?: $post->post_name;
      break;

    case 'page':
      $body['type'] = 'page';
      $body['uri']  = rtrim(parse_url(get_permalink($post_id), PHP_URL_PATH), '/') . '/';
      break;

    case 'product':
      $body['type'] = 'product';
      $body['slug'] = $post->post_name;
      break;

    default:
      // Trigger a broader revalidation for unknown post types
      $body['type'] = 'pages';
      break;
  }

  // Also revalidate shared resources when publishing
  if ($post->post_status === 'publish') {
    $payloads[] = ['type' => 'home', 'secret' => $secret, 'timestamp' => round(microtime(true) * 1000)];
    $payloads[] = ['type' => 'menu', 'secret' => $secret, 'timestamp' => round(microtime(true) * 1000)];
  }

  $payloads[] = $body;

  foreach ($payloads as $payload) {
    wp_remote_post(trailingslashit($site_url) . 'api/revalidate', [
      'headers' => ['Content-Type' => 'application/json'],
      'body'    => wp_json_encode($payload),
      'timeout' => 10,
      'blocking' => false,
    ]);
  }
}, 10, 3);

// WooCommerce product updates (when WC is active)
add_action('woocommerce_update_product', function ($product_id) {
  $product = wc_get_product($product_id);
  if (!$product) return;

  $secret = defined('REVALIDATION_SECRET') ? REVALIDATION_SECRET : (getenv('REVALIDATION_SECRET') ?: '');
  $site_url = defined('NEXTJS_SITE_URL') ? NEXTJS_SITE_URL : (getenv('NEXTJS_SITE_URL') ?: '');
  if (!$secret || !$site_url) return;

  $payload = [
    'secret'    => $secret,
    'timestamp' => round(microtime(true) * 1000),
    'type'      => 'product',
    'slug'      => $product->get_slug(),
  ];

  wp_remote_post(trailingslashit($site_url) . 'api/revalidate', [
    'headers' => ['Content-Type' => 'application/json'],
    'body'    => wp_json_encode($payload),
    'timeout' => 10,
    'blocking' => false,
  ]);
});
