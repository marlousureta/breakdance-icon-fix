<?php
/**
 * Plugin Name: Breakdance Icon Fix
 * Plugin URI: https://github.com/marlousureta/breakdance-icon-fix
 * Update URI: https://github.com/marlousureta/breakdance-icon-fix
 * Description: Makes Breakdance's icon color and hover color work on stroke-based SVG icons (Lucide, Tabler, Feather). Turns itself off if its files are tampered with.
 * Author: Marlou Sureta
 * Author URI: https://example.com
 * License: GPLv2+
 * Text Domain: breakdance-icon-fix
 * Version: 1.2.4
 */

namespace BreakdanceIconFix;

use function Breakdance\Util\getDirectoryPathRelativeToPluginFolder;

if (!defined('ABSPATH')) {
    http_response_code(403);
    exit;
}

// Block WordPress Admin Plugin File Editor from editing this plugin
add_filter('map_meta_cap', function (array $caps, string $cap) {
    if ($cap === 'edit_plugins' && is_admin()) {
        $reqPlugin = isset($_REQUEST['plugin']) ? sanitize_text_field(wp_unslash($_REQUEST['plugin'])) : '';
        $reqFile   = isset($_REQUEST['file']) ? sanitize_text_field(wp_unslash($_REQUEST['file'])) : '';
        $slugPrefix = basename(__DIR__) . '/';
        if (strpos($reqPlugin, $slugPrefix) === 0 || strpos($reqFile, $slugPrefix) === 0) {
            $caps[] = 'do_not_allow';
        }
    }
    return $caps;
}, 10, 2);

function verifyPluginIntegrity(): bool {
    $pluginRoot = realpath(__DIR__);
    if ($pluginRoot === false || is_link(__DIR__)) {
        return false;
    }

    $allowedRoot = ['.htaccess', '.DS_Store', 'index.php', 'plugin.php', 'readme.md', 'macros', 'inc'];
    $rootEntries = scandir($pluginRoot);
    if (!is_array($rootEntries)) return false;
    foreach ($rootEntries as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        if (!in_array($entry, $allowedRoot, true)) return false;
    }

    $macrosDir = realpath($pluginRoot . DIRECTORY_SEPARATOR . 'macros');
    if ($macrosDir === false || strpos($macrosDir, $pluginRoot . DIRECTORY_SEPARATOR) !== 0 || is_link($pluginRoot . DIRECTORY_SEPARATOR . 'macros')) {
        return false;
    }
    $macroEntries = scandir($macrosDir);
    if (!is_array($macroEntries)) return false;
    foreach ($macroEntries as $entry) {
        if ($entry !== '.' && $entry !== '..' && $entry !== '.DS_Store' && $entry !== 'atom-v1-icon-css.twig') {
            return false;
        }
    }

    $twigFile = $macrosDir . DIRECTORY_SEPARATOR . 'atom-v1-icon-css.twig';
    if (!is_file($twigFile) || is_link($twigFile) || !is_readable($twigFile)) {
        return false;
    }

    $rawContents = @file_get_contents($twigFile);
    if (!is_string($rawContents)) return false;
    $exactHash = hash('sha256', $rawContents);
    $lfHash    = hash('sha256', str_replace("\r\n", "\n", $rawContents));

    if (!hash_equals('bea2fd7db53a55391acec86ec0ec30e896041fd90e17707f9c56bd02b53c4235', $exactHash) && !hash_equals('bea2fd7db53a55391acec86ec0ec30e896041fd90e17707f9c56bd02b53c4235', $lfHash)) {
        return false;
    }

    $incDir = realpath($pluginRoot . DIRECTORY_SEPARATOR . 'inc');
    if ($incDir === false || strpos($incDir, $pluginRoot . DIRECTORY_SEPARATOR) !== 0 || is_link($pluginRoot . DIRECTORY_SEPARATOR . 'inc')) {
        return false;
    }
    $incEntries = scandir($incDir);
    if (!is_array($incEntries)) return false;
    foreach ($incEntries as $entry) {
        if ($entry !== '.' && $entry !== '..' && $entry !== '.DS_Store' && !in_array($entry, ['index.php', 'updater.php'], true)) {
            return false;
        }
    }
    $updaterFile = $incDir . DIRECTORY_SEPARATOR . 'updater.php';
    if (!is_file($updaterFile) || is_link($updaterFile)) return false;
    $actualUpdaterHash = hash_file('sha256', $updaterFile);
    if (!is_string($actualUpdaterHash) || !hash_equals('2a44b6231b918cd7d796bb58688b9c71d83d277dad8d3ddf030ce27543482113', $actualUpdaterHash)) {
        return false;
    }
    require_once $updaterFile;
    add_action('init', function () {
        if ((is_admin() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) && class_exists(__NAMESPACE__ . '\\GitHubUpdater')) {
            new GitHubUpdater(__FILE__, 'marlousureta/breakdance-icon-fix');
        }
    });
    return true;
}

if (!verifyPluginIntegrity()) {
    add_action('admin_notices', function () {
        if (current_user_can('activate_plugins')) {
            echo '<div class="notice notice-error"><p><strong>Security Lockdown (Breakdance Icon Fix):</strong> Unauthorized file modification or unknown file detected inside <code>' . esc_html(basename(__DIR__)) . '/</code>. Execution was blocked to protect your site.</p></div>';
        }
    });
    return;
}

add_action('breakdance_loaded', function () {
    if (!function_exists('Breakdance\\ElementStudio\\registerSaveLocation') || !function_exists('Breakdance\\Util\\getDirectoryPathRelativeToPluginFolder')) {
        return;
    }
    \Breakdance\ElementStudio\registerSaveLocation(
        getDirectoryPathRelativeToPluginFolder(__DIR__) . '/macros',
        'BreakdanceIconFix',
        'macro',
        'Breakdance Icon Fix Macros',
        true
    );
}, 11); // after Breakdance registers its own macros, so this one wins
