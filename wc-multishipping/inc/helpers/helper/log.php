<?php

function wms_remove_legacy_logs()
{
    $directories = [WMS_LOG];
    $uploads = wp_upload_dir();
    if (empty($uploads['error']) && !empty($uploads['basedir'])) {
        $directories[] = trailingslashit($uploads['basedir']).'wc-multishipping-logs/';
    }
    foreach ($directories as $directory) {
        foreach (glob($directory.'log_*.txt') ?: [] as $legacy) {
            if (preg_match('/^log_[0-9]{4}_[0-9]{2}(?:_[a-zA-Z0-9]{32})?\\.txt$/', basename($legacy))) @unlink($legacy);
        }
    }
}
add_action('init', 'wms_remove_legacy_logs', 0);

function wms_log_platform_allows_private_storage($family)
{
    return strncasecmp($family, 'WIN', 3) !== 0 && strncasecmp($family, 'CYGWIN', 6) !== 0;
}

function wms_log_path_is_within($path, $root)
{
    $path = str_replace('\\', '/', $path);
    $root = rtrim(str_replace('\\', '/', $root), '/');
    if (preg_match('/^[a-zA-Z]:\//', $root) || strpos($root, '//') === 0) {
        $path = strtolower($path);
        $root = strtolower($root);
    }
    return $path === $root || strpos($path, $root.'/') === 0;
}

function wms_log_directory()
{
    if (!wms_log_platform_allows_private_storage(PHP_OS)) return false;
    $document_root = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    $wordpress_root = realpath(ABSPATH);
    $uploads = wp_upload_dir();
    $uploads_root = !empty($uploads['basedir']) && empty($uploads['error']) ? realpath($uploads['basedir']) : false;
    $content_root = realpath(WP_CONTENT_DIR);
    if (!$document_root || !$wordpress_root || !$uploads_root || !$content_root) return false;

    $base = defined('WMS_PRIVATE_LOG_DIR') ? WMS_PRIVATE_LOG_DIR : dirname($document_root).'/wc-multishipping-logs';
    if (!is_string($base) || !$base || !is_dir($base) && !wp_mkdir_p($base)) return false;
    $base = realpath($base);
    if (!$base) return false;

    $directory = trailingslashit($base).hash('sha256', ABSPATH).'/';
    if (!is_dir($directory) && !wp_mkdir_p($directory)) return false;
    $resolved = realpath($directory);
    if (!$resolved) return false;
    foreach ([$document_root, $wordpress_root, $uploads_root, $content_root] as $served_root) {
        if (wms_log_path_is_within($resolved, $served_root)) return false;
    }
    @chmod($resolved, 0700);
    clearstatcache(true, $resolved);
    $mode = @fileperms($resolved);
    if ($mode === false || ($mode & 0077) !== 0 || !is_writable($resolved)) return false;

    return trailingslashit($resolved);
}

function wms_log_file_for_time($time)
{
    $directory = wms_log_directory();
    if (!$directory) return false;

    $secret = get_option('wms_log_filename_secret', '');
    if (!is_string($secret) || !preg_match('/^[a-zA-Z0-9]{32}$/', $secret)) {
        $candidate = wp_generate_password(32, false, false);
        add_option('wms_log_filename_secret', $candidate, '', 'no');
        $secret = get_option('wms_log_filename_secret', '');
        if (!is_string($secret) || !preg_match('/^[a-zA-Z0-9]{32}$/', $secret)) return false;
    }
    $file = $directory.'log_'.date('Y_W', $time).'_'.$secret.'.txt';
    clearstatcache(true, $file);
    $status = @lstat($file);
    if ($status !== false && ($status['mode'] & 0170000) !== 0100000) return false;
    return $file;
}

function wms_logger($error)
{
    if (empty($error)) return false;
    $file = wms_get_current_log();
    if (!$file) return false;

    clearstatcache(true, $file);
    $path_status = @lstat($file);
    if ($path_status !== false && ($path_status['mode'] & 0170000) !== 0100000) return false;

    $previous_umask = umask(0077);
    try {
        $handle = @fopen($file, 'ab');
    } finally {
        umask($previous_umask);
    }
    if (!$handle) return false;

    $handle_status = @fstat($handle);
    clearstatcache(true, $file);
    $path_status = @lstat($file);
    if (!$handle_status || !$path_status || ($handle_status['mode'] & 0170000) !== 0100000 || ($path_status['mode'] & 0170000) !== 0100000 || $handle_status['dev'] !== $path_status['dev'] || $handle_status['ino'] !== $path_status['ino']) {
        fclose($handle);
        return false;
    }

    @chmod($file, 0600);
    clearstatcache(true, $file);
    $handle_status = @fstat($handle);
    if (!$handle_status || ($handle_status['mode'] & 0077) !== 0) {
        fclose($handle);
        return false;
    }

    $message = '['.date('Y-m-d H:i:s').']: '.$error."\r\n";
    $length = strlen($message);
    $written = 0;
    while ($written < $length) {
        $count = @fwrite($handle, substr($message, $written));
        if ($count === false || $count === 0) {
            fclose($handle);
            return false;
        }
        $written += $count;
    }
    $flushed = @fflush($handle);
    fclose($handle);
    return $flushed;
}

function wms_delete_log()
{
    $directory = wms_log_directory();
    $secret = get_option('wms_log_filename_secret', '');
    if (!$directory || !is_string($secret) || !preg_match('/^[a-zA-Z0-9]{32}$/', $secret)) return;
    foreach (glob($directory.'log_????_??_'.$secret.'.txt') ?: [] as $file) {
        if (is_file($file) && !is_link($file) && filemtime($file) < time() - 1209600) @unlink($file);
    }
}
add_action('init', 'wms_delete_log', 1);

function wms_get_current_log()
{
    return wms_log_file_for_time(time());
}
