<?php
namespace BreakdanceIconFix;

if (!defined('ABSPATH')) {
    http_response_code(403);
    exit;
}

final class GitHubUpdater {
    private $file;
    private $plugin;
    private $basename;
    private $active;
    private $repo;
    private $githubResponse = null;

    public function __construct($file, $repo) {
        if (!preg_match('/^[a-zA-Z0-9_.-]+\/[a-zA-Z0-9_.-]+$/', $repo)) return;
        $this->file = $file;
        $this->repo = $repo;
        $this->basename = plugin_basename($file); // admin_init never runs for background updates

        add_action('admin_init', [$this, 'setPluginProperties']);
        add_filter('pre_set_site_transient_update_plugins', [$this, 'modifyTransient'], 10, 1);
        add_filter('plugins_api', [$this, 'pluginPopup'], 10, 3);
        add_filter('upgrader_post_install', [$this, 'afterInstall'], 10, 3);
    }

    public function setPluginProperties() {
        if (!function_exists('get_plugin_data')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $this->plugin   = get_plugin_data($this->file, false, false);
        $this->basename = plugin_basename($this->file);
        $this->active   = is_plugin_active($this->basename);
    }

    private function isAllowedPackageUrl($url) {
        if (!is_string($url) || strpos($url, 'https://') !== 0) return false;
        $parsed = wp_parse_url($url);
        if (empty($parsed['host']) || empty($parsed['path'])) return false;
        $host = strtolower($parsed['host']);
        $path = strtolower($parsed['path']);
        $expectedRepo = '/' . strtolower($this->repo) . '/';
        $expectedApi  = '/repos/' . strtolower($this->repo) . '/';

        return ($host === 'github.com' && strpos($path, $expectedRepo) === 0)
            || ($host === 'api.github.com' && strpos($path, $expectedApi) === 0);
    }

    private function getRepositoryInfo() {
        if (!is_null($this->githubResponse)) return;
        $transientKey = 'bd_icon_fix_gh_' . md5($this->repo);
        $cached = get_transient($transientKey);
        if (is_array($cached)) {
            $this->githubResponse = $cached;
            return;
        }
        $requestUri = sprintf('https://api.github.com/repos/%s/releases/latest', $this->repo);
        $response = wp_remote_get($requestUri, [
            'timeout'     => 10,
            'redirection' => 3,
            'sslverify'   => true,
            'headers'     => [
                'Accept'     => 'application/vnd.github.v3+json',
                'User-Agent' => 'WordPress-BDIconFix-Updater'
            ]
        ]);
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) return;
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['tag_name']) || !is_string($body['tag_name'])) return;
        $cleanTag = preg_replace('/[^0-9a-zA-Z._-]/', '', ltrim($body['tag_name'], 'vV'));
        if (empty($cleanTag)) return;

        $packageUrl = '';
        if (!empty($body['assets'][0]['browser_download_url']) && $this->isAllowedPackageUrl($body['assets'][0]['browser_download_url'])) {
            $packageUrl = esc_url_raw($body['assets'][0]['browser_download_url']);
        } elseif (!empty($body['zipball_url']) && $this->isAllowedPackageUrl($body['zipball_url'])) {
            $packageUrl = esc_url_raw($body['zipball_url']);
        }
        if (empty($packageUrl)) return;

        $this->githubResponse = [
            'version'      => $cleanTag,
            'package'      => $packageUrl,
            'published_at' => sanitize_text_field($body['published_at'] ?? ''),
            'body'         => wp_kses_post($body['body'] ?? '')
        ];
        set_transient($transientKey, $this->githubResponse, 6 * HOUR_IN_SECONDS);
    }

    public function modifyTransient($transient) {
        if (!is_object($transient) || empty($transient->checked)) return $transient;
        if (empty($this->basename)) $this->basename = plugin_basename($this->file);
        // Updates come from GitHub only: drop any offer from a wordpress.org plugin with the same folder name
        unset($transient->response[$this->basename]);
        $this->getRepositoryInfo();
        if (empty($this->githubResponse)) return $transient;
        $currentVersion = isset($transient->checked[$this->basename]) ? (string) $transient->checked[$this->basename] : '0.0.0';
        $obj = new \stdClass();
        $obj->id          = $this->basename;
        $obj->slug        = dirname($this->basename);
        $obj->plugin      = $this->basename;
        $obj->new_version = $this->githubResponse['version'];
        $obj->url         = esc_url_raw('https://github.com/' . $this->repo);
        $obj->package     = $this->githubResponse['package'];
        if (version_compare($this->githubResponse['version'], $currentVersion, 'gt')) {
            $transient->response[$this->basename] = $obj;
        } else {
            $transient->no_update[$this->basename] = $obj; // lets WordPress offer "Enable auto-updates"
        }
        return $transient;
    }

    public function pluginPopup($result, $action, $args) {
        if ($action !== 'plugin_information' || empty($args->slug) || empty($this->basename)) return $result;
        if ($args->slug !== dirname($this->basename)) return $result;
        $this->getRepositoryInfo();
        if (empty($this->githubResponse)) return $result;
        $plugin = new \stdClass();
        $plugin->name          = sanitize_text_field($this->plugin['Name'] ?? '');
        $plugin->slug          = dirname($this->basename);
        $plugin->version       = $this->githubResponse['version'];
        $plugin->author        = sanitize_text_field($this->plugin['AuthorName'] ?? '');
        $plugin->homepage      = esc_url_raw($this->plugin['PluginURI'] ?? '');
        $plugin->last_updated  = $this->githubResponse['published_at'];
        $plugin->sections      = [
            'description' => wp_kses_post($this->plugin['Description'] ?? ''),
            'changelog'   => nl2br($this->githubResponse['body'])
        ];
        $plugin->download_link = $this->githubResponse['package'];
        return $plugin;
    }

    public function afterInstall($response, $hookExtra, $result) {
        if (empty($hookExtra['plugin']) || $hookExtra['plugin'] !== $this->basename) return $result;
        if (!wp_doing_cron() && !(defined('WP_CLI') && WP_CLI) && !current_user_can('update_plugins')) return $result;
        global $wp_filesystem;
        if (!$wp_filesystem) return $result;
        $installDirectory = plugin_dir_path($this->file);
        $wp_filesystem->move($result['destination'], $installDirectory);
        $result['destination'] = $installDirectory;
        if ($this->active) activate_plugin($this->basename);
        return $result;
    }
}
