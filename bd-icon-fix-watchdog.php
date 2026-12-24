<?php
/**
 * Plugin Name: Breakdance Icon Fix — External Anti-Tamper Watchdog (MU-Plugin)
 * Description: Place in wp-content/mu-plugins/bd-icon-fix-watchdog.php (chmod 444). Verifies SHA-256 integrity of breakdance-icon-fix/plugin.php & macros BEFORE WordPress loads regular plugins!
 * Version: 1.2.4
 */

if (!defined('ABSPATH')) {
    http_response_code(403);
    exit;
}

// Runs at once, not on a hook: on multisite, network-activated plugins load before 'muplugins_loaded'
(static function () {
    $slug       = 'breakdance-icon-fix';
    $pluginRel  = $slug . '/plugin.php';
    $pluginDir  = WP_PLUGIN_DIR . DIRECTORY_SEPARATOR . $slug;
    $pluginFile = $pluginDir . DIRECTORY_SEPARATOR . 'plugin.php';
    $twigFile   = $pluginDir . DIRECTORY_SEPARATOR . 'macros' . DIRECTORY_SEPARATOR . 'atom-v1-icon-css.twig';

    if (!is_dir($pluginDir)) return;

    $tampered = false;
    $allowedRoot = ['.htaccess', '.DS_Store', 'index.php', 'plugin.php', 'readme.md', 'macros', 'inc'];
    $entries = @scandir($pluginDir);
    if (!is_array($entries)) {
        $tampered = true;
    } else {
        foreach ($entries as $entry) {
            if ($entry !== '.' && $entry !== '..' && !in_array($entry, $allowedRoot, true)) {
                $tampered = true;
                break;
            }
        }
    }

    $verifyHash = static function (string $path, string $expectedExact, string $expectedLf): bool {
        if (!is_file($path) || is_link($path) || !is_readable($path)) return false;
        $raw = @file_get_contents($path);
        if (!is_string($raw)) return false;
        return hash_equals($expectedExact, hash('sha256', $raw))
            || hash_equals($expectedLf, hash('sha256', str_replace("\r\n", "\n", $raw)));
    };

    $currentHashes = static function () use ($pluginFile, $twigFile): array {
        return array_map(static function (string $path): string {
            return is_file($path) && !is_link($path) ? (string) @hash_file('sha256', $path) : '';
        }, [$pluginFile, $twigFile]);
    };
    $updatesKey  = 'bd_icon_fix_watchdog_' . md5($slug);
    $isBuiltIn   = $verifyHash($pluginFile, '8a2cccfb9f004034a2ba73b086fb1e0675ace883870d54dc20efd6b5aa3a6532', '8a2cccfb9f004034a2ba73b086fb1e0675ace883870d54dc20efd6b5aa3a6532') && $verifyHash($twigFile, 'bea2fd7db53a55391acec86ec0ec30e896041fd90e17707f9c56bd02b53c4235', 'bea2fd7db53a55391acec86ec0ec30e896041fd90e17707f9c56bd02b53c4235');
    $verified    = $currentHashes();
    if (!$tampered && !$isBuiltIn && !in_array($verified, (array) get_site_option($updatesKey, []), true)) $tampered = true;

    // Runs after the updater (priority 10) has moved the new files into place. Never registered while tampered.
    if (!$tampered) {
        add_filter('upgrader_post_install', function ($response, $hookExtra, $result) use ($slug, $pluginRel, $updatesKey, $currentHashes, $verified) {
            $isUpdate = ($hookExtra['plugin'] ?? '') === $pluginRel;
            // Plugins > Add New > Upload Plugin sends no plugin name, only the folder it installed into
            $isUpload = ($hookExtra['type'] ?? '') === 'plugin' && ($hookExtra['action'] ?? '') === 'install'
                && is_array($result) && ($result['destination_name'] ?? '') === $slug;
            if (!is_wp_error($response) && ($isUpdate || $isUpload)) {
                $new = $currentHashes();
                if (!in_array('', $new, true)) {
                    // Keep the version being replaced too, in case WordPress rolls the update back
                    update_site_option($updatesKey, [$new, $verified]);
                }
            }
            return $response;
        }, 100, 3);
    }

    if ($tampered) {
        add_filter('option_active_plugins', function ($plugins) use ($pluginRel) {
            if (!is_array($plugins)) return $plugins;
            return array_values(array_diff($plugins, [$pluginRel]));
        }, 1);
        add_filter('site_option_active_sitewide_plugins', function ($plugins) use ($pluginRel) {
            if (is_array($plugins)) unset($plugins[$pluginRel]);
            return $plugins;
        }, 1);

        add_action('admin_notices', function () use ($slug) {
            if (current_user_can('activate_plugins')) {
                echo '<div class="notice notice-error"><p><strong>MU-Watchdog Security Lockdown:</strong> File modification or unauthorized file detected in <code>wp-content/plugins/' . esc_html($slug) . '/</code>. The plugin was blocked before execution.</p></div>';
            }
        });
    }
})();
