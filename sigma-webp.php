<?php
/**
 * Plugin Name: Sigma WebP Auto-Converter
 * Description: Automatically generates WebP versions of uploaded images. Bulk convert via Tools → WebP Converter.
 * Version:     1.6
 * Author:      Sigma Tax Pro
 *
 * Place this file in /wp-content/mu-plugins/sigma-webp.php
 */

if (!defined('ABSPATH')) exit;

// ──────────────────────────────────────────────
//  Custom image sizes for responsive images
// ──────────────────────────────────────────────

add_action('after_setup_theme', function () {
    add_image_size('sigma-sm', 320, 320, false);   // ~150-300px display
    add_image_size('sigma-md', 480, 480, false);   // ~400px display (mascot etc.)
    add_image_size('sigma-lg', 800, 800, false);   // ~768px display
});

// ──────────────────────────────────────────────
//  Core conversion function
// ──────────────────────────────────────────────

if (!function_exists('sigma_generate_webp')) {
function sigma_generate_webp($file_path) {
    $info = pathinfo($file_path);
    $ext  = strtolower($info['extension'] ?? '');
    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) return false;

    $webp_path = $info['dirname'] . DIRECTORY_SEPARATOR . $info['filename'] . '.webp';

    // Imagick
    if (extension_loaded('imagick')) {
        try {
            $img = new Imagick($file_path);
            $img->setImageFormat('webp');
            $img->setOption('webp:method', '6');
            $img->setOption('webp:quality', '82');
            $ok = $img->writeImage($webp_path);
            $img->clear();
            if ($ok) { @chmod($webp_path, 0644); touch($webp_path, filemtime($file_path)); return true; }
        } catch (Exception $e) { }
    }

    // GD
    if (!extension_loaded('gd') || !function_exists('imagewebp')) return false;

    $image = null;
    if ($ext === 'png') {
        $image = @imagecreatefrompng($file_path);
        if ($image) {
            imagepalettetotruecolor($image);
            imagealphablending($image, true);
            imagesavealpha($image, true);
        }
    } else {
        $image = @imagecreatefromjpeg($file_path);
    }

    if (!$image) return false;

    $result = @imagewebp($image, $webp_path, 82);
    imagedestroy($image);
    if (!$result) return false;

    @chmod($webp_path, 0644);
    touch($webp_path, filemtime($file_path));
    return true;
}
}

// ──────────────────────────────────────────────
//  Auto-convert on upload
// ──────────────────────────────────────────────

add_action('wp_generate_attachment_metadata', function ($metadata, $attachment_id) {
    if (!is_array($metadata) || empty($metadata['file'])) return $metadata;
    $upload_dir = wp_upload_dir();
    $base_path  = $upload_dir['basedir'] . '/' . dirname($metadata['file']);
    sigma_generate_webp($upload_dir['basedir'] . '/' . $metadata['file']);
    if (!empty($metadata['sizes'])) {
        foreach ($metadata['sizes'] as $size) {
            if (empty($size['file'])) continue;
            sigma_generate_webp($base_path . '/' . $size['file']);
        }
    }
    return $metadata;
}, 10, 2);

// ──────────────────────────────────────────────
//  Get all JPEG/PNG files in uploads/
// ──────────────────────────────────────────────

if (!function_exists('sigma_get_image_files')) {
function sigma_get_image_files() {
    $upload_dir = wp_upload_dir();
    $basedir    = $upload_dir['basedir'];
    $files      = [];
    $iterator   = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($basedir, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($iterator as $f) {
        if (!$f->isFile()) continue;
        $ext = strtolower($f->getExtension());
        if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) continue;
        $files[] = $f->getPathname();
    }
    return $files;
}
}

// ──────────────────────────────────────────────
//  Delete all .webp files
// ──────────────────────────────────────────────

if (!function_exists('sigma_delete_webp_files')) {
function sigma_delete_webp_files() {
    $upload_dir = wp_upload_dir();
    $basedir    = $upload_dir['basedir'];
    $count      = 0;
    $iterator   = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($basedir, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($iterator as $f) {
        if ($f->isFile() && strtolower($f->getExtension()) === 'webp') {
            @unlink($f->getPathname());
            $count++;
        }
    }
    return $count;
}
}

// ──────────────────────────────────────────────
//  AJAX batch handler  (processes N files per request)
// ──────────────────────────────────────────────

add_action('wp_ajax_sigma_webp_batch', function () {
    if (!current_user_can('manage_options')) wp_die('Forbidden');

    $batch_size = isset($_POST['batch_size']) ? min((int) $_POST['batch_size'], 20) : 10;
    $offset     = isset($_POST['offset']) ? max((int) $_POST['offset'], 0) : 0;

    $all   = sigma_get_image_files();
    $total = count($all);
    $batch = array_slice($all, $offset, $batch_size);

    $processed = 0;
    $errors    = [];
    foreach ($batch as $path) {
        if (sigma_generate_webp($path)) {
            $processed++;
        } else {
            $errors[] = basename($path);
        }
    }

    $next_offset = $offset + count($batch);

    wp_send_json([
        'success'   => true,
        'offset'    => $next_offset,
        'processed' => $processed,
        'errors'    => $errors,
        'total'     => $total,
        'remaining' => max(0, $total - $next_offset),
        'done'      => $next_offset >= $total,
    ]);
});

// ──────────────────────────────────────────────
//  Diagnostics
// ──────────────────────────────────────────────

function sigma_webp_diagnostics() {
    $upload_dir = wp_upload_dir();
    $base       = $upload_dir['basedir'];
    $base_url   = $upload_dir['baseurl'];

    $all = sigma_get_image_files();
    $webp_count = 0;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($it as $f) {
        if ($f->isFile() && strtolower($f->getExtension()) === 'webp') $webp_count++;
    }

    $info = [
        'gd'               => extension_loaded('gd') ? (gd_info()['GD Version'] ?? 'yes') : false,
        'imagick'          => extension_loaded('imagick') ? (Imagick::getVersion()['versionString'] ?? 'yes') : false,
        'imagewebp_func'   => function_exists('imagewebp'),
        'uploads_writable' => is_writable($base),
        'total_jpg_png'    => count($all),
        'total_webp'       => $webp_count,
        'php_user'         => function_exists('get_current_user') ? get_current_user() : 'N/A',
    ];

    // Test-convert one file
    $test = null;
    foreach ($all as $f) {
        $wp = pathinfo($f, PATHINFO_DIRNAME) . '/' . pathinfo($f, PATHINFO_FILENAME) . '.webp';
        $conv = sigma_generate_webp($f);
        $exists = file_exists($wp);
        $test = [
            'file'        => basename($f),
            'full_path'   => $f,
            'converted'   => $conv ? 'ok' : 'fail',
            'webp_exists' => $exists ? 'yes' : 'no',
            'webp_url'    => $base_url . str_replace('\\', '/', substr($wp, strlen($base))),
            'orig_url'    => $base_url . str_replace('\\', '/', substr($f, strlen($base))),
        ];
        if ($exists) {
            $test['webp_perms'] = substr(sprintf('%o', fileperms($wp)), -4);
            $test['webp_size']  = size_format(filesize($wp));
        }
        break;
    }
    $info['test'] = $test;
    return $info;
}

// ──────────────────────────────────────────────
//  Admin page
// ──────────────────────────────────────────────

add_action('admin_menu', function () {
    add_management_page('WebP Converter', 'WebP Converter', 'manage_options', 'sigma-webp', 'sigma_webp_admin_page');
});

function sigma_webp_admin_page() {
    if (!current_user_can('manage_options')) return;

    $delete_msg = '';
    if (isset($_POST['sigma_webp_delete']) && check_admin_referer('sigma_webp_bulk')) {
        $d = sigma_delete_webp_files();
        $delete_msg = '<div class="notice notice-warning inline" style="margin:12px 0"><p>Deleted ' . (int) $d . ' .webp files.</p></div>';
    }

    $diag = null;
    if (isset($_POST['sigma_webp_diag']) && check_admin_referer('sigma_webp_bulk')) {
        $diag = sigma_webp_diagnostics();
        // If test produced a webp that is accessible, report the HTTP code
        if ($diag && !empty($diag['test']['webp_exists']) && $diag['test']['webp_exists'] === 'yes') {
            $resp = wp_remote_get($diag['test']['webp_url'], ['timeout' => 10]);
            $diag['test']['webp_http'] = is_wp_error($resp) ? $resp->get_error_message() : wp_remote_retrieve_response_code($resp);
        }
    }

    ?>
    <div class="wrap">
        <h1>Sigma WebP Converter</h1>
        <p>Converts JPEG/PNG images in <code>wp-content/uploads/</code> to WebP using AJAX batches (no timeout).</p>

        <?php echo $delete_msg; ?>

        <!-- Delete form -->
        <form method="post" style="display:inline-block;margin-right:12px">
            <?php wp_nonce_field('sigma_webp_bulk'); ?>
            <button type="submit" name="sigma_webp_delete" value="1" class="button"
                    onclick="return confirm('Delete ALL .webp files in uploads/?')">
                🗑 Delete All WebP Files
            </button>
        </form>

        <!-- Start batch conversion -->
        <button id="sigma-webp-start" class="button button-primary" style="font-size:15px;padding:6px 28px;height:auto">
            ▶ Run Batch Conversion
        </button>

        <div id="sigma-webp-progress" style="margin:16px 0;display:none">
            <div style="background:#e5e5e5;border-radius:3px;height:24px;position:relative;overflow:hidden;max-width:500px">
                <div id="sigma-webp-bar" style="background:#2271b1;height:24px;width:0;border-radius:3px;transition:width .3s"></div>
            </div>
            <p id="sigma-webp-status" style="font-size:13px;color:#333"></p>
            <div id="sigma-webp-errors" style="margin:8px 0;max-height:200px;overflow-y:auto"></div>
        </div>

        <hr style="margin:24px 0">

        <h2>Diagnostics</h2>
        <form method="post">
            <?php wp_nonce_field('sigma_webp_bulk'); ?>
            <input type="hidden" name="sigma_webp_diag" value="1">
            <button type="submit" class="button">Run Diagnostics</button>
        </form>

        <?php if ($diag): ?>
        <div style="background:#f0f6fc;padding:12px 16px;margin:12px 0;border-radius:4px;font-family:monospace;font-size:13px;line-height:1.8;overflow-x:auto">
            <strong>PHP:</strong><br>
            &nbsp;GD: <?php echo $diag['gd'] ? '✅ ' . esc_html($diag['gd']) : '❌'; ?><br>
            &nbsp;Imagick: <?php echo $diag['imagick'] ? '✅ ' . esc_html($diag['imagick']) : '❌'; ?><br>
            &nbsp;<code>imagewebp()</code>: <?php echo $diag['imagewebp_func'] ? '✅' : '❌'; ?><br>
            &nbsp;Uploads writable: <?php echo $diag['uploads_writable'] ? '✅' : '❌'; ?><br>
            &nbsp;PHP user: <?php echo esc_html($diag['php_user']); ?><br><br>

            <strong>Files:</strong><br>
            &nbsp;JPEG/PNG in uploads/: <?php echo (int) $diag['total_jpg_png']; ?><br>
            &nbsp;WebP in uploads/: <?php echo (int) $diag['total_webp']; ?><br><br>

            <?php if ($diag['test']): $t = $diag['test']; ?>
            <strong>Test conversion:</strong><br>
            &nbsp;File: <code><?php echo esc_html($t['file']); ?></code><br>
            &nbsp;Result: <?php echo $t['converted']; ?><br>
            &nbsp;WebP on disk: <?php echo $t['webp_exists']; ?>
            <?php if (!empty($t['webp_perms'])): ?> (perms: <?php echo $t['webp_perms']; ?>, size: <?php echo $t['webp_size']; ?>)<?php endif; ?><br>
            &nbsp;Original: <a href="<?php echo esc_url($t['orig_url']); ?>" target="_blank"><?php echo esc_html($t['orig_url']); ?></a><br>
            &nbsp;WebP: <a href="<?php echo esc_url($t['webp_url']); ?>" target="_blank"><?php echo esc_html($t['webp_url']); ?></a>
            <?php if (!empty($t['webp_http'])): ?> — HTTP <?php echo esc_html($t['webp_http']); ?><?php endif; ?><br>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <script>
    (function() {
        var startBtn = document.getElementById('sigma-webp-start');
        var bar      = document.getElementById('sigma-webp-bar');
        var status   = document.getElementById('sigma-webp-status');
        var errDiv   = document.getElementById('sigma-webp-errors');
        var progress = document.getElementById('sigma-webp-progress');

        startBtn.addEventListener('click', function() {
            startBtn.disabled = true;
            startBtn.textContent = '⏳ Running…';
            progress.style.display = 'block';
            errDiv.innerHTML = '';
            bar.style.width = '0';
            status.textContent = 'Scanning files…';

            var allErrors = [];
            var nonce = '<?php echo wp_create_nonce('sigma_webp_ajax'); ?>';

            function step(offset, batchSize) {
                var formData = new FormData();
                formData.append('action', 'sigma_webp_batch');
                formData.append('offset', offset);
                formData.append('batch_size', batchSize);
                formData.append('_ajax_nonce', nonce);

                fetch(ajaxurl, { method: 'POST', body: formData })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (!data.success) {
                            status.textContent = '❌ AJAX error';
                            startBtn.disabled = false;
                            startBtn.textContent = '▶ Run Batch Conversion';
                            return;
                        }

                        var done = data.total - data.remaining;
                        var pct  = data.total > 0 ? (done / data.total * 100) : 0;

                        bar.style.width = Math.min(pct, 100) + '%';
                        status.textContent = done + ' / ' + data.total + ' done' +
                            (data.remaining > 0 ? ' (' + data.remaining + ' remaining)' : '');

                        if (data.errors && data.errors.length) {
                            data.errors.forEach(function(e) {
                                allErrors.push(e);
                                var el = document.createElement('div');
                                el.style.cssText = 'color:#b32d2e;font-size:12px';
                                el.textContent = '⚠ ' + e;
                                errDiv.appendChild(el);
                            });
                        }

                        if (data.done) {
                            status.textContent = '✅ Done! ' + data.total + ' / ' + data.total + ' files processed' +
                                (allErrors.length ? ' (' + allErrors.length + ' errors)' : '');
                            startBtn.disabled = false;
                            startBtn.textContent = '▶ Run Batch Conversion';
                            bar.style.width = '100%';
                        } else {
                            step(data.offset, batchSize);
                        }
                    })
                    .catch(function(err) {
                        status.textContent = '❌ Network error — retrying…';
                        setTimeout(function() { step(offset, batchSize); }, 2000);
                    });
            }

            // First request batch size = 5 to avoid timeout
            step(0, 5);
        });
    })();
    </script>
    <?php
}

// ──────────────────────────────────────────────
//  WP-CLI
// ──────────────────────────────────────────────

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('sigma webp', function () {
        $all   = sigma_get_image_files();
        $total = count($all);
        $ok    = 0; $fail = 0;
        foreach ($all as $f) {
            if (sigma_generate_webp($f)) $ok++; else $fail++;
        }
        WP_CLI::success("Done. $ok converted, $fail failed (out of $total files).");
    });
}
