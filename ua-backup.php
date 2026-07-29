<?php
/**
 * Plugin Name: UA Backup Pro
 * Plugin URI: https://uaserver.pp.ua/product/ua-backup/
 * Description: Потужний плагін для резервного копіювання WordPress з автооновленням та підтримкою української та англійської мов.
 * Version: 1.0.0
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua
 * Text Domain: ua-backup-pro
 * Domain Path: /languages
 * GitHub Plugin URI: portallcomua/ua-backup-pro
 * License: GPLv2 or later
 * 
 * @package UA_Backup_Pro
 */

// Захист від прямого доступу
if (!defined('ABSPATH')) {
    exit;
}

// ============================================================
// 1. ВИЗНАЧЕННЯ КОНСТАНТ (ДОДАТКОВО)
// ============================================================
define('UA_BACKUP_PRO_VERSION', '1.0.0');
define('UA_BACKUP_PRO_FILE', __FILE__);
define('UA_BACKUP_PRO_DIR', plugin_dir_path(__FILE__));
define('UA_BACKUP_PRO_URL', plugin_dir_url(__FILE__));
define('UA_BACKUP_PRO_SLUG', 'ua-backup-pro');

// ============================================================
// 2. АВТОМАТИЧНЕ ВИЗНАЧЕННЯ МОВИ ПЛАГІНА (ДОДАТКОВО)
// ============================================================
/**
 * Визначає мову плагіна на основі мови сайту
 * Якщо сайт українською - плагін українською, інакше - англійською
 * 
 * @since 1.0.0
 * @return string Локаль плагіна
 */
function ua_backup_pro_get_locale() {
    $site_language = get_locale();
    return ($site_language === 'uk' || strpos($site_language, 'uk_') === 0) ? 'uk_UA' : 'en_US';
}
add_filter('plugin_locale', 'ua_backup_pro_get_locale', 10, 1);

/**
 * Завантаження файлів перекладів
 * 
 * @since 1.0.0
 */
function ua_backup_pro_load_textdomain() {
    $locale = ua_backup_pro_get_locale();
    $mo_file = UA_BACKUP_PRO_DIR . 'languages/ua-backup-pro-' . $locale . '.mo';
    
    if (file_exists($mo_file)) {
        load_textdomain('ua-backup-pro', $mo_file);
    } else {
        load_plugin_textdomain('ua-backup-pro', false, dirname(plugin_basename(__FILE__)) . '/languages/');
    }
}
add_action('init', 'ua_backup_pro_load_textdomain');

// ============================================================
// 3. АВТОМАТИЧНЕ ОНОВЛЕННЯ З GITHUB (ДОДАТКОВО)
// ============================================================
/**
 * Клас для оновлення плагіна з GitHub
 * Використовує GitHub API для перевірки нових версій
 * 
 * @since 1.0.0
 */
if (!class_exists('UA_Backup_Pro_Updater')) {
    class UA_Backup_Pro_Updater {
        
        private $plugin_slug;
        private $plugin_file;
        private $github_repo;
        private $github_api_url;
        private $access_token;
        
        public function __construct($plugin_file, $github_repo, $access_token = '') {
            $this->plugin_slug = plugin_basename($plugin_file);
            $this->plugin_file = $plugin_file;
            $this->github_repo = $github_repo;
            $this->github_api_url = 'https://api.github.com/repos/' . $github_repo . '/releases/latest';
            $this->access_token = $access_token;
            
            add_filter('pre_set_site_transient_update_plugins', array($this, 'check_for_updates'));
            add_filter('plugins_api', array($this, 'plugin_info'), 10, 3);
            add_filter('upgrader_post_install', array($this, 'after_install'), 10, 3);
        }
        
        /**
         * Перевіряє наявність оновлень
         */
        public function check_for_updates($transient) {
            if (empty($transient->checked)) {
                return $transient;
            }
            
            $remote_version = $this->get_remote_version();
            $current_version = UA_BACKUP_PRO_VERSION;
            
            if ($remote_version && version_compare($remote_version, $current_version, '>')) {
                $plugin_data = get_plugin_data($this->plugin_file);
                
                $transient->response[$this->plugin_slug] = (object) array(
                    'slug' => $this->plugin_slug,
                    'plugin' => $this->plugin_slug,
                    'new_version' => $remote_version,
                    'url' => $plugin_data['PluginURI'],
                    'package' => $this->get_download_url(),
                    'tested' => get_bloginfo('version'),
                    'compatibility' => new stdClass(),
                );
            }
            
            return $transient;
        }
        
        /**
         * Отримує інформацію про плагін для API WordPress
         */
        public function plugin_info($false, $action, $args) {
            if ($action !== 'plugin_information' || $args->slug !== $this->plugin_slug) {
                return $false;
            }
            
            $remote_info = $this->get_remote_info();
            if (!$remote_info) {
                return $false;
            }
            
            $plugin_data = get_plugin_data($this->plugin_file);
            
            return (object) array(
                'name' => $plugin_data['Name'],
                'slug' => $this->plugin_slug,
                'version' => $remote_info['tag_name'] ?? UA_BACKUP_PRO_VERSION,
                'author' => $plugin_data['Author'],
                'author_profile' => $plugin_data['AuthorURI'],
                'requires' => '5.0',
                'tested' => get_bloginfo('version'),
                'requires_php' => '7.4',
                'homepage' => $plugin_data['PluginURI'],
                'sections' => array(
                    'description' => $plugin_data['Description'],
                    'changelog' => $this->get_changelog(),
                ),
                'download_link' => $this->get_download_url(),
                'banners' => array(
                    'low' => UA_BACKUP_PRO_URL . 'assets/banner-772x250.png',
                    'high' => UA_BACKUP_PRO_URL . 'assets/banner-1544x500.png',
                ),
            );
        }
        
        /**
         * Отримує віддалену версію з GitHub
         */
        private function get_remote_version() {
            $remote_info = $this->get_remote_info();
            return $remote_info ? $remote_info['tag_name'] : null;
        }
        
        /**
         * Отримує інформацію про реліз з GitHub API
         */
        private function get_remote_info() {
            $cache_key = 'ua_backup_pro_github_info';
            $cached = get_transient($cache_key);
            
            if ($cached !== false) {
                return $cached;
            }
            
            $args = array(
                'headers' => array(
                    'Accept' => 'application/json',
                    'User-Agent' => 'UA-Backup-Pro-Plugin',
                ),
            );
            
            if (!empty($this->access_token)) {
                $args['headers']['Authorization'] = 'token ' . $this->access_token;
            }
            
            $response = wp_remote_get($this->github_api_url, $args);
            
            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
                return false;
            }
            
            $data = json_decode(wp_remote_retrieve_body($response), true);
            
            if (!$data || empty($data['tag_name'])) {
                return false;
            }
            
            set_transient($cache_key, $data, 12 * HOUR_IN_SECONDS);
            return $data;
        }
        
        /**
         * Отримує URL для завантаження оновлення
         */
        private function get_download_url() {
            $remote_info = $this->get_remote_info();
            if ($remote_info && isset($remote_info['zipball_url'])) {
                return $remote_info['zipball_url'];
            }
            
            return 'https://github.com/' . $this->github_repo . '/archive/main.zip';
        }
        
        /**
         * Отримує журнал змін з GitHub
         */
        private function get_changelog() {
            $remote_info = $this->get_remote_info();
            if ($remote_info && isset($remote_info['body'])) {
                return $remote_info['body'];
            }
            return __('Changelog available on GitHub.', 'ua-backup-pro');
        }
        
        /**
         * Дії після встановлення оновлення
         */
        public function after_install($response, $hook_extra, $result) {
            global $wp_filesystem;
            
            $plugin_folder = WP_PLUGIN_DIR . '/' . dirname($this->plugin_slug);
            $wp_filesystem->move($result['destination'], $plugin_folder);
            $result['destination'] = $plugin_folder;
            
            return $result;
        }
    }
}

// ============================================================
// 4. ОСНОВНИЙ КЛАС ПЛАГІНА (ДОПРАЦЬОВАНИЙ)
// ============================================================
if (!class_exists('UA_Backup_Pro')) {
    class UA_Backup_Pro {
        
        private static $instance = null;
        private $backup_dir;
        private $admin_notices = array();
        
        // ДОДАТКОВІ ВЛАСТИВОСТІ ДЛЯ НОВОГО ФУНКЦІОНАЛУ
        private $backup_files_dir;
        private $backup_db_dir;
        
        /**
         * Конструктор класу (ДОПРАЦЬОВАНО)
         */
        private function __construct() {
            // ДОДАНО: Ініціалізація нових констант
            $this->init_constants();
            
            // ДОДАНО: Створення необхідних директорій
            $this->init_directories();
            
            // Існуючі хуки
            add_action('admin_menu', array($this, 'add_admin_menu'));
            add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
            add_action('wp_ajax_ua_backup_pro_create_backup', array($this, 'ajax_create_backup'));
            add_action('wp_ajax_ua_backup_pro_delete_backup', array($this, 'ajax_delete_backup'));
            add_action('wp_ajax_ua_backup_pro_restore_backup', array($this, 'ajax_restore_backup'));
            add_action('wp_ajax_ua_backup_pro_cleanup_old_backups', array($this, 'ajax_cleanup_old_backups'));
            add_action('wp_ajax_ua_backup_pro_download_backup', array($this, 'ajax_download_backup'));
            
            // ДОДАНО: Крон-завдання для автоматичних бекапів
            add_action('wp_ajax_ua_backup_pro_schedule_backup', array($this, 'ajax_schedule_backup'));
            add_action('ua_backup_pro_scheduled_backup', array($this, 'create_scheduled_backup'));
            
            // ДОДАНО: Налаштування розкладу
            add_filter('cron_schedules', array($this, 'add_cron_schedules'));
            
            // ДОДАНО: Посилання на налаштування на сторінці плагінів
            add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_action_links'));
            
            // ДОДАНО: Обробка активації/деактивації
            register_activation_hook(__FILE__, array($this, 'activate'));
            register_deactivation_hook(__FILE__, array($this, 'deactivate'));
            
            // ДОДАНО: Хуки для безпеки
            add_action('admin_init', array($this, 'check_security'));
            
            // ДОДАНО: Ініціалізація апдейтера
            $this->init_updater();
        }
        
        /**
         * Отримує екземпляр класу (Singleton)
         */
        public static function get_instance() {
            if (self::$instance === null) {
                self::$instance = new self();
            }
            return self::$instance;
        }
        
        // ============================================================
        // ДОДАНО: НОВІ МЕТОДИ ДЛЯ РОЗШИРЕННЯ ФУНКЦІОНАЛУ
        // ============================================================
        
        /**
         * Ініціалізація констант
         * 
         * @since 1.0.0
         */
        private function init_constants() {
            if (!defined('UA_BACKUP_PRO_PATH')) {
                define('UA_BACKUP_PRO_PATH', WP_CONTENT_DIR . '/ua-backup-pro/');
            }
            if (!defined('UA_BACKUP_PRO_BACKUPS_DIR')) {
                define('UA_BACKUP_PRO_BACKUPS_DIR', UA_BACKUP_PRO_PATH . 'backups/');
            }
            if (!defined('UA_BACKUP_PRO_FILES_DIR')) {
                define('UA_BACKUP_PRO_FILES_DIR', UA_BACKUP_PRO_BACKUPS_DIR . 'files/');
            }
            if (!defined('UA_BACKUP_PRO_DB_DIR')) {
                define('UA_BACKUP_PRO_DB_DIR', UA_BACKUP_PRO_BACKUPS_DIR . 'database/');
            }
            if (!defined('UA_BACKUP_PRO_TEMP_DIR')) {
                define('UA_BACKUP_PRO_TEMP_DIR', UA_BACKUP_PRO_PATH . 'temp/');
            }
            if (!defined('UA_BACKUP_PRO_LOG_DIR')) {
                define('UA_BACKUP_PRO_LOG_DIR', UA_BACKUP_PRO_PATH . 'logs/');
            }
        }
        
        /**
         * Створення необхідних директорій
         * 
         * @since 1.0.0
         */
        private function init_directories() {
            $directories = array(
                UA_BACKUP_PRO_PATH,
                UA_BACKUP_PRO_BACKUPS_DIR,
                UA_BACKUP_PRO_FILES_DIR,
                UA_BACKUP_PRO_DB_DIR,
                UA_BACKUP_PRO_TEMP_DIR,
                UA_BACKUP_PRO_LOG_DIR,
            );
            
            foreach ($directories as $dir) {
                if (!file_exists($dir)) {
                    wp_mkdir_p($dir);
                    $this->create_htaccess($dir);
                    $this->create_index_html($dir);
                }
            }
            
            $this->backup_dir = UA_BACKUP_PRO_PATH;
            $this->backup_files_dir = UA_BACKUP_PRO_FILES_DIR;
            $this->backup_db_dir = UA_BACKUP_PRO_DB_DIR;
        }
        
        /**
         * Створює .htaccess для захисту директорії
         * 
         * @since 1.0.0
         * @param string $dir Шлях до директорії
         */
        private function create_htaccess($dir) {
            $htaccess_path = $dir . '.htaccess';
            if (!file_exists($htaccess_path)) {
                file_put_contents($htaccess_path, "Order deny,allow\nDeny from all");
            }
        }
        
        /**
         * Створює index.html для захисту директорії
         * 
         * @since 1.0.0
         * @param string $dir Шлях до директорії
         */
        private function create_index_html($dir) {
            $index_path = $dir . 'index.html';
            if (!file_exists($index_path)) {
                file_put_contents($index_path, '<!DOCTYPE html><html><head><title>Access Denied</title></head><body>Access Denied</body></html>');
            }
        }
        
        /**
         * Ініціалізація апдейтера
         * 
         * @since 1.0.0
         */
        private function init_updater() {
            new UA_Backup_Pro_Updater(
                __FILE__,
                'portallcomua/ua-backup-pro'
            );
        }
        
        /**
         * Активація плагіна
         * 
         * @since 1.0.0
         */
        public function activate() {
            $this->init_directories();
            
            if (!wp_next_scheduled('ua_backup_pro_scheduled_backup')) {
                wp_schedule_event(time(), 'daily', 'ua_backup_pro_scheduled_backup');
            }
            
            // Додаємо опції за замовчуванням
            add_option('ua_backup_pro_settings', array(
                'backup_frequency' => 'daily',
                'keep_backups' => 5,
                'backup_files' => true,
                'backup_database' => true,
                'email_notifications' => true,
                'notification_email' => get_option('admin_email'),
                'auto_backup_enabled' => false,
            ));
        }
        
        /**
         * Деактивація плагіна
         * 
         * @since 1.0.0
         */
        public function deactivate() {
            $timestamp = wp_next_scheduled('ua_backup_pro_scheduled_backup');
            if ($timestamp) {
                wp_unschedule_event($timestamp, 'ua_backup_pro_scheduled_backup');
            }
        }
        
        /**
         * Додає кастомні розклади для крон
         * 
         * @since 1.0.0
         * @param array $schedules Існуючі розклади
         * @return array Оновлені розклади
         */
        public function add_cron_schedules($schedules) {
            $schedules['weekly'] = array(
                'interval' => 604800,
                'display' => __('Once Weekly', 'ua-backup-pro')
            );
            $schedules['monthly'] = array(
                'interval' => 2592000,
                'display' => __('Once Monthly', 'ua-backup-pro')
            );
            return $schedules;
        }
        
        /**
         * Додає посилання на налаштування
         * 
         * @since 1.0.0
         * @param array $links Існуючі посилання
         * @return array Оновлені посилання
         */
        public function add_action_links($links) {
            $settings_link = '<a href="admin.php?page=ua-backup-pro">' . __('Settings', 'ua-backup-pro') . '</a>';
            array_unshift($links, $settings_link);
            return $links;
        }
        
        /**
         * Перевірка безпеки
         * 
         * @since 1.0.0
         */
        public function check_security() {
            if (!file_exists(UA_BACKUP_PRO_PATH . '.htaccess')) {
                $this->create_htaccess(UA_BACKUP_PRO_PATH);
            }
            
            if (is_writable(UA_BACKUP_PRO_PATH)) {
                $this->add_admin_notice(
                    'warning',
                    __('UA Backup Pro: Backup directory is writable. For security, consider setting permissions to 755.', 'ua-backup-pro')
                );
            }
        }
        
        /**
         * Додає адмін-повідомлення
         * 
         * @since 1.0.0
         * @param string $type Тип повідомлення
         * @param string $message Текст повідомлення
         */
        private function add_admin_notice($type, $message) {
            $this->admin_notices[] = array(
                'type' => $type,
                'message' => $message
            );
            
            add_action('admin_notices', array($this, 'display_admin_notices'));
        }
        
        /**
         * Відображає адмін-повідомлення
         * 
         * @since 1.0.0
         */
        public function display_admin_notices() {
            foreach ($this->admin_notices as $notice) {
                echo '<div class="notice notice-' . esc_attr($notice['type']) . ' is-dismissible"><p>' . esc_html($notice['message']) . '</p></div>';
            }
        }
        
        /**
         * Крон-завдання для автоматичного бекапу
         * 
         * @since 1.0.0
         */
        public function create_scheduled_backup() {
            $settings = get_option('ua_backup_pro_settings', array());
            if (empty($settings['auto_backup_enabled'])) {
                return;
            }
            
            $this->create_backup('full');
        }
        
        /**
         * Форматує розмір файлу
         * 
         * @since 1.0.0
         * @param int $bytes Розмір у байтах
         * @return string Відформатований розмір
         */
        private function format_file_size($bytes) {
            if ($bytes >= 1073741824) {
                return number_format($bytes / 1073741824, 2) . ' GB';
            } elseif ($bytes >= 1048576) {
                return number_format($bytes / 1048576, 2) . ' MB';
            } elseif ($bytes >= 1024) {
                return number_format($bytes / 1024, 2) . ' KB';
            }
            return $bytes . ' B';
        }
        
        /**
         * Логує помилку
         * 
         * @since 1.0.0
         * @param string $message Текст помилки
         */
        private function log_error($message) {
            $log_file = UA_BACKUP_PRO_LOG_DIR . 'error.log';
            $log_entry = date('Y-m-d H:i:s') . ' - ' . $message . PHP_EOL;
            file_put_contents($log_file, $log_entry, FILE_APPEND);
        }
        
        /**
         * AJAX обробник налаштування розкладу (ДОДАНО)
         * 
         * @since 1.0.0
         */
        public function ajax_schedule_backup() {
            $this->verify_nonce();
            
            $frequency = isset($_POST['frequency']) ? sanitize_text_field($_POST['frequency']) : 'daily';
            $enabled = isset($_POST['enabled']) ? (bool)$_POST['enabled'] : false;
            
            $settings = get_option('ua_backup_pro_settings', array());
            $settings['backup_frequency'] = $frequency;
            $settings['auto_backup_enabled'] = $enabled;
            
            // Зберігаємо додаткові налаштування
            if (isset($_POST['keep_backups'])) {
                $settings['keep_backups'] = intval($_POST['keep_backups']);
            }
            if (isset($_POST['email_notifications'])) {
                $settings['email_notifications'] = (bool)$_POST['email_notifications'];
            }
            if (isset($_POST['notification_email'])) {
                $settings['notification_email'] = sanitize_email($_POST['notification_email']);
            }
            
            update_option('ua_backup_pro_settings', $settings);
            
            wp_clear_scheduled_hook('ua_backup_pro_scheduled_backup');
            
            if ($enabled) {
                wp_schedule_event(time(), $frequency, 'ua_backup_pro_scheduled_backup');
            }
            
            wp_send_json_success(array('message' => __('Schedule updated successfully.', 'ua-backup-pro')));
        }
        
        // ============================================================
        // ІСНУЮЧІ МЕТОДИ (ЗБЕРЕЖЕНІ ТА ДОПРАЦЬОВАНІ)
        // ============================================================
        
        /**
         * Додає меню в адмінці (ДОПРАЦЬОВАНО)
         */
        public function add_admin_menu() {
            add_menu_page(
                'UA Backup Pro',
                'UA Backup Pro',
                'manage_options',
                'ua-backup-pro',
                array($this, 'render_admin_page'),
                'dashicons-backup',
                30
            );
            
            // ДОДАНО: Підменю для налаштувань
            add_submenu_page(
                'ua-backup-pro',
                __('Settings', 'ua-backup-pro'),
                __('Settings', 'ua-backup-pro'),
                'manage_options',
                'ua-backup-pro-settings',
                array($this, 'render_settings_page')
            );
        }
        
        /**
         * Підключає стилі та скрипти (ДОПРАЦЬОВАНО)
         */
        public function enqueue_admin_assets($hook) {
            if (strpos($hook, 'ua-backup-pro') === false) {
                return;
            }
            
            wp_enqueue_style(
                'ua-backup-pro-admin',
                UA_BACKUP_PRO_URL . 'assets/admin.css',
                array(),
                UA_BACKUP_PRO_VERSION
            );
            
            wp_enqueue_script(
                'ua-backup-pro-admin',
                UA_BACKUP_PRO_URL . 'assets/admin.js',
                array('jquery', 'wp-util'),
                UA_BACKUP_PRO_VERSION,
                true
            );
            
            wp_localize_script('ua-backup-pro-admin', 'ua_backup_pro', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('ua_backup_pro_nonce'),
                'strings' => array(
                    'confirm_delete' => __('Are you sure you want to delete this backup?', 'ua-backup-pro'),
                    'confirm_restore' => __('Are you sure you want to restore this backup? This will overwrite current files.', 'ua-backup-pro'),
                    'creating_backup' => __('Creating backup...', 'ua-backup-pro'),
                    'backup_created' => __('Backup created successfully!', 'ua-backup-pro'),
                    'backup_failed' => __('Backup creation failed!', 'ua-backup-pro'),
                    'deleting_backup' => __('Deleting backup...', 'ua-backup-pro'),
                    'restoring_backup' => __('Restoring backup...', 'ua-backup-pro'),
                )
            ));
        }
        
        /**
         * Створює резервну копію (ДОПРАЦЬОВАНО)
         */
        public function create_backup($type = 'full') {
            $backup_id = time();
            $timestamp = date('Y-m-d_H-i-s');
            $backup_data = array(
                'id' => $backup_id,
                'timestamp' => $timestamp,
                'type' => $type,
                'files' => array(),
                'database' => null,
                'size' => 0,
            );
            
            try {
                if ($type === 'full' || $type === 'files') {
                    $backup_data['files'] = $this->backup_files($backup_id);
                }
                
                if ($type === 'full' || $type === 'database') {
                    $backup_data['database'] = $this->backup_database($backup_id);
                }
                
                $backup_data['size'] = $this->calculate_backup_size($backup_data);
                $this->save_backup_info($backup_data);
                $this->send_backup_notification($backup_data);
                $this->cleanup_old_backups();
                
                return $backup_data;
                
            } catch (Exception $e) {
                $this->log_error('Backup creation failed: ' . $e->getMessage());
                return false;
            }
        }
        
        /**
         * Створює бекап файлів (ДОПРАЦЬОВАНО)
         */
        private function backup_files($backup_id) {
            $files_to_backup = $this->get_files_to_backup();
            $backup_path = $this->backup_files_dir . $backup_id . '/';
            wp_mkdir_p($backup_path);
            
            $backup_files = array();
            $total_size = 0;
            
            foreach ($files_to_backup as $file) {
                $relative_path = $this->get_relative_path($file);
                $dest_path = $backup_path . $relative_path;
                $dest_dir = dirname($dest_path);
                
                if (!file_exists($dest_dir)) {
                    wp_mkdir_p($dest_dir);
                }
                
                if (is_dir($file)) {
                    $this->copy_directory($file, $dest_path);
                    $backup_files[] = $relative_path;
                } elseif (is_file($file)) {
                    if (copy($file, $dest_path)) {
                        $backup_files[] = $relative_path;
                        $total_size += filesize($file);
                    }
                }
            }
            
            $zip_path = $this->backup_files_dir . 'backup_files_' . $backup_id . '.zip';
            $zip_created = $this->create_zip_from_directory($backup_path, $zip_path);
            
            if ($zip_created) {
                $this->delete_directory($backup_path);
                return $zip_path;
            }
            
            return false;
        }
        
        /**
         * Створює бекап бази даних (ДОПРАЦЬОВАНО)
         */
        private function backup_database($backup_id) {
            global $wpdb;
            
            $backup_path = $this->backup_db_dir . 'backup_db_' . $backup_id . '.sql';
            $handle = fopen($backup_path, 'w');
            
            if (!$handle) {
                throw new Exception('Cannot create database backup file');
            }
            
            $tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
            
            foreach ($tables as $table) {
                $table_name = $table[0];
                
                $create_table = $wpdb->get_row("SHOW CREATE TABLE `$table_name`", ARRAY_N);
                if ($create_table) {
                    fwrite($handle, "DROP TABLE IF EXISTS `$table_name`;\n");
                    fwrite($handle, $create_table[1] . ";\n\n");
                }
                
                $rows = $wpdb->get_results("SELECT * FROM `$table_name`", ARRAY_A);
                if ($rows) {
                    foreach ($rows as $row) {
                        $values = array_map(function($value) use ($wpdb) {
                            return $wpdb->prepare('%s', $value);
                        }, $row);
                        
                        $columns = implode('`, `', array_keys($row));
                        $values_str = implode(', ', $values);
                        
                        fwrite($handle, "INSERT INTO `$table_name` (`$columns`) VALUES ($values_str);\n");
                    }
                    fwrite($handle, "\n");
                }
            }
            
            fclose($handle);
            
            $zip_path = $this->backup_db_dir . 'backup_db_' . $backup_id . '.zip';
            $zip_created = $this->create_zip($backup_path, $zip_path);
            
            if ($zip_created) {
                unlink($backup_path);
                return $zip_path;
            }
            
            return false;
        }
        
        /**
         * Отримує список файлів для бекапу (ДОПРАЦЬОВАНО)
         */
        private function get_files_to_backup() {
            $files = array();
            $excluded_paths = array(
                UA_BACKUP_PRO_PATH,
                WP_CONTENT_DIR . '/cache',
                WP_CONTENT_DIR . '/uploads/ua-backup-pro',
            );
            
            $directories = array(
                ABSPATH . 'wp-content',
                ABSPATH . 'wp-includes',
                ABSPATH . 'wp-admin',
            );
            
            $root_files = array(
                'wp-config.php',
                'index.php',
                'wp-blog-header.php',
                'wp-load.php',
                'wp-login.php',
                'wp-settings.php',
            );
            
            foreach ($root_files as $file) {
                $path = ABSPATH . $file;
                if (file_exists($path)) {
                    $files[] = $path;
                }
            }
            
            foreach ($directories as $dir) {
                if (is_dir($dir)) {
                    $this->add_directory_files($dir, $files, $excluded_paths);
                }
            }
            
            return $files;
        }
        
        /**
         * Рекурсивно додає файли з директорії (ДОПРАЦЬОВАНО)
         */
        private function add_directory_files($dir, &$files, $excluded_paths) {
            if (in_array($dir, $excluded_paths)) {
                return;
            }
            
            $items = scandir($dir);
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                
                $path = $dir . '/' . $item;
                
                if (in_array($path, $excluded_paths)) {
                    continue;
                }
                
                if (is_dir($path)) {
                    $this->add_directory_files($path, $files, $excluded_paths);
                } else {
                    $files[] = $path;
                }
            }
        }
        
        /**
         * Отримує відносний шлях (ДОПРАЦЬОВАНО)
         */
        private function get_relative_path($path) {
            $abspath = ABSPATH;
            if (strpos($path, $abspath) === 0) {
                return substr($path, strlen($abspath));
            }
            return $path;
        }
        
        /**
         * Копіює директорію рекурсивно (ДОПРАЦЬОВАНО)
         */
        private function copy_directory($source, $destination) {
            if (!is_dir($destination)) {
                wp_mkdir_p($destination);
            }
            
            $items = scandir($source);
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                
                $src_path = $source . '/' . $item;
                $dest_path = $destination . '/' . $item;
                
                if (is_dir($src_path)) {
                    $this->copy_directory($src_path, $dest_path);
                } else {
                    copy($src_path, $dest_path);
                }
            }
        }
        
        /**
         * Створює ZIP-архів (ДОПРАЦЬОВАНО)
         */
        private function create_zip($source, $destination) {
            if (!class_exists('ZipArchive')) {
                $this->log_error('ZipArchive class not found. Please enable PHP zip extension.');
                return false;
            }
            
            $zip = new ZipArchive();
            if ($zip->open($destination, ZipArchive::CREATE) !== true) {
                return false;
            }
            
            $zip->addFile($source, basename($source));
            $zip->close();
            
            return file_exists($destination);
        }
        
        /**
         * Створює ZIP-архів з директорії (ДОПРАЦЬОВАНО)
         */
        private function create_zip_from_directory($source_dir, $destination) {
            if (!class_exists('ZipArchive')) {
                $this->log_error('ZipArchive class not found. Please enable PHP zip extension.');
                return false;
            }
            
            $zip = new ZipArchive();
            if ($zip->open($destination, ZipArchive::CREATE) !== true) {
                return false;
            }
            
            $this->add_files_to_zip($source_dir, $zip, $source_dir);
            $zip->close();
            
            return file_exists($destination);
        }
        
        /**
         * Рекурсивно додає файли до ZIP (ДОПРАЦЬОВАНО)
         */
        private function add_files_to_zip($dir, &$zip, $base_dir) {
            $items = scandir($dir);
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                
                $path = $dir . '/' . $item;
                $relative_path = substr($path, strlen($base_dir) + 1);
                
                if (is_dir($path)) {
                    $this->add_files_to_zip($path, $zip, $base_dir);
                } else {
                    $zip->addFile($path, $relative_path);
                }
            }
        }
        
        /**
         * Видаляє директорію рекурсивно (ДОПРАЦЬОВАНО)
         */
        private function delete_directory($dir) {
            if (!is_dir($dir)) {
                return;
            }
            
            $items = scandir($dir);
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                
                $path = $dir . '/' . $item;
                if (is_dir($path)) {
                    $this->delete_directory($path);
                } else {
                    unlink($path);
                }
            }
            
            rmdir($dir);
        }
        
        /**
         * Обчислює розмір бекапу (ДОПРАЦЬОВАНО)
         */
        private function calculate_backup_size($backup_data) {
            $size = 0;
            
            if ($backup_data['files'] && file_exists($backup_data['files'])) {
                $size += filesize($backup_data['files']);
            }
            
            if ($backup_data['database'] && file_exists($backup_data['database'])) {
                $size += filesize($backup_data['database']);
            }
            
            return $size;
        }
        
        /**
         * Зберігає інформацію про бекап (ДОПРАЦЬОВАНО)
         */
        private function save_backup_info($backup_data) {
            $backups = get_option('ua_backup_pro_backups', array());
            
            if (count($backups) >= 20) {
                $backups = array_slice($backups, -19);
            }
            
            $backups[] = $backup_data;
            update_option('ua_backup_pro_backups', $backups);
        }
        
        /**
         * Отримує список бекапів (ДОПРАЦЬОВАНО)
         */
        private function get_backups() {
            return get_option('ua_backup_pro_backups', array());
        }
        
        /**
         * Очищає старі бекапи (ДОПРАЦЬОВАНО)
         */
        public function cleanup_old_backups() {
            $settings = get_option('ua_backup_pro_settings', array());
            $keep_count = isset($settings['keep_backups']) ? intval($settings['keep_backups']) : 5;
            
            $backups = $this->get_backups();
            if (count($backups) <= $keep_count) {
                return;
            }
            
            usort($backups, function($a, $b) {
                return $a['id'] - $b['id'];
            });
            
            $to_delete = array_slice($backups, 0, count($backups) - $keep_count);
            $remaining = array_slice($backups, count($backups) - $keep_count);
            
            foreach ($to_delete as $backup) {
                $this->delete_backup_files($backup);
            }
            
            update_option('ua_backup_pro_backups', $remaining);
        }
        
        /**
         * Видаляє файли бекапу (ДОПРАЦЬОВАНО)
         */
        private function delete_backup_files($backup) {
            if ($backup['files'] && file_exists($backup['files'])) {
                unlink($backup['files']);
            }
            
            if ($backup['database'] && file_exists($backup['database'])) {
                unlink($backup['database']);
            }
        }
        
        /**
         * Відправляє сповіщення про бекап (ДОПРАЦЬОВАНО)
         */
        private function send_backup_notification($backup_data) {
            $settings = get_option('ua_backup_pro_settings', array());
            if (empty($settings['email_notifications'])) {
                return;
            }
            
            $to = isset($settings['notification_email']) ? $settings['notification_email'] : get_option('admin_email');
            $subject = sprintf(
                __('Backup Completed - %s', 'ua-backup-pro'),
                get_bloginfo('name')
            );
            
            $size = $this->format_file_size($backup_data['size']);
            $message = sprintf(
                __("Backup completed successfully!\n\nDate: %s\nType: %s\nSize: %s\n\nFiles: %s\nDatabase: %s", 'ua-backup-pro'),
                $backup_data['timestamp'],
                $backup_data['type'],
                $size,
                basename($backup_data['files']),
                basename($backup_data['database'])
            );
            
            wp_mail($to, $subject, $message);
        }
        
        /**
         * AJAX обробник створення бекапу (ДОПРАЦЬОВАНО)
         */
        public function ajax_create_backup() {
            $this->verify_nonce();
            
            $type = isset($_POST['type']) ? sanitize_text_field($_POST['type']) : 'full';
            $result = $this->create_backup($type);
            
            if ($result) {
                wp_send_json_success(array(
                    'message' => __('Backup created successfully!', 'ua-backup-pro'),
                    'backup' => $result
                ));
            } else {
                wp_send_json_error(array(
                    'message' => __('Failed to create backup.', 'ua-backup-pro')
                ));
            }
        }
        
        /**
         * AJAX обробник видалення бекапу (ДОПРАЦЬОВАНО)
         */
        public function ajax_delete_backup() {
            $this->verify_nonce();
            
            $backup_id = isset($_POST['backup_id']) ? intval($_POST['backup_id']) : 0;
            if (!$backup_id) {
                wp_send_json_error(array('message' => __('Invalid backup ID.', 'ua-backup-pro')));
            }
            
            $backups = $this->get_backups();
            $found = false;
            
            foreach ($backups as $key => $backup) {
                if ($backup['id'] == $backup_id) {
                    $this->delete_backup_files($backup);
                    unset($backups[$key]);
                    $found = true;
                    break;
                }
            }
            
            if ($found) {
                update_option('ua_backup_pro_backups', array_values($backups));
                wp_send_json_success(array('message' => __('Backup deleted successfully.', 'ua-backup-pro')));
            } else {
                wp_send_json_error(array('message' => __('Backup not found.', 'ua-backup-pro')));
            }
        }
        
        /**
         * AJAX обробник відновлення бекапу (ДОПРАЦЬОВАНО)
         */
        public function ajax_restore_backup() {
            $this->verify_nonce();
            
            $backup_id = isset($_POST['backup_id']) ? intval($_POST['backup_id']) : 0;
            if (!$backup_id) {
                wp_send_json_error(array('message' => __('Invalid backup ID.', 'ua-backup-pro')));
            }
            
            $backups = $this->get_backups();
            $backup = null;
            
            foreach ($backups as $b) {
                if ($b['id'] == $backup_id) {
                    $backup = $b;
                    break;
                }
            }
            
            if (!$backup) {
                wp_send_json_error(array('message' => __('Backup not found.', 'ua-backup-pro')));
            }
            
            $result = $this->restore_backup($backup);
            
            if ($result) {
                wp_send_json_success(array('message' => __('Backup restored successfully!', 'ua-backup-pro')));
            } else {
                wp_send_json_error(array('message' => __('Failed to restore backup.', 'ua-backup-pro')));
            }
        }
        
        /**
         * AJAX обробник завантаження бекапу (ДОПРАЦЬОВАНО)
         */
        public function ajax_download_backup() {
            $this->verify_nonce();
            
            $backup_id = isset($_GET['backup_id']) ? intval($_GET['backup_id']) : 0;
            $type = isset($_GET['type']) ? sanitize_text_field($_GET['type']) : 'files';
            
            if (!$backup_id) {
                wp_die('Invalid backup ID');
            }
            
            $backups = $this->get_backups();
            $backup = null;
            
            foreach ($backups as $b) {
                if ($b['id'] == $backup_id) {
                    $backup = $b;
                    break;
                }
            }
            
            if (!$backup) {
                wp_die('Backup not found');
            }
            
            $file = ($type === 'database') ? $backup['database'] : $backup['files'];
            if (!$file || !file_exists($file)) {
                wp_die('File not found');
            }
            
            header('Content-Description: File Transfer');
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . basename($file) . '"');
            header('Content-Length: ' . filesize($file));
            readfile($file);
            exit;
        }
        
        /**
         * Перевіряє nonce для AJAX запитів (ДОПРАЦЬОВАНО)
         */
        private function verify_nonce() {
            if (!check_ajax_referer('ua_backup_pro_nonce', 'nonce', false)) {
                wp_send_json_error(array('message' => __('Security check failed.', 'ua-backup-pro')));
            }
            
            if (!current_user_can('manage_options')) {
                wp_send_json_error(array('message' => __('You do not have permission to perform this action.', 'ua-backup-pro')));
            }
        }
        
        /**
         * Рендерить головну сторінку адміністрування (ДОПРАЦЬОВАНО)
         */
        public function render_admin_page() {
            $backups = $this->get_backups();
            $settings = get_option('ua_backup_pro_settings', array());
            ?>
            <div class="wrap ua-backup-pro-wrap">
                <h1><?php echo esc_html__('UA Backup Pro', 'ua-backup-pro'); ?></h1>
                
                <div class="ua-backup-pro-grid">
                    <div class="ua-backup-pro-col ua-backup-pro-col-left">
                        <div class="ua-backup-pro-card">
                            <h2><?php echo esc_html__('Create Backup', 'ua-backup-pro'); ?></h2>
                            <p><?php echo esc_html__('Create a new backup of your WordPress site.', 'ua-backup-pro'); ?></p>
                            
                            <div class="ua-backup-pro-actions">
                                <button type="button" class="button button-primary button-hero" id="ua-backup-pro-create-full">
                                    <?php echo esc_html__('Full Backup', 'ua-backup-pro'); ?>
                                </button>
                                <button type="button" class="button button-hero" id="ua-backup-pro-create-files">
                                    <?php echo esc_html__('Files Only', 'ua-backup-pro'); ?>
                                </button>
                                <button type="button" class="button button-hero" id="ua-backup-pro-create-database">
                                    <?php echo esc_html__('Database Only', 'ua-backup-pro'); ?>
                                </button>
                            </div>
                            
                            <div class="ua-backup-pro-progress" style="display:none;">
                                <div class="ua-backup-pro-progress-bar"></div>
                                <span class="ua-backup-pro-progress-text">
                                    <?php echo esc_html__('Creating backup...', 'ua-backup-pro'); ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="ua-backup-pro-card">
                            <h2><?php echo esc_html__('Settings', 'ua-backup-pro'); ?></h2>
                            
                            <form id="ua-backup-pro-settings-form">
                                <table class="form-table">
                                    <tr>
                                        <th scope="row">
                                            <label for="backup_frequency">
                                                <?php echo esc_html__('Backup Frequency', 'ua-backup-pro'); ?>
                                            </label>
                                        </th>
                                        <td>
                                            <select name="backup_frequency" id="backup_frequency">
                                                <option value="daily" <?php selected($settings['backup_frequency'] ?? '', 'daily'); ?>>
                                                    <?php echo esc_html__('Daily', 'ua-backup-pro'); ?>
                                                </option>
                                                <option value="weekly" <?php selected($settings['backup_frequency'] ?? '', 'weekly'); ?>>
                                                    <?php echo esc_html__('Weekly', 'ua-backup-pro'); ?>
                                                </option>
                                                <option value="monthly" <?php selected($settings['backup_frequency'] ?? '', 'monthly'); ?>>
                                                    <?php echo esc_html__('Monthly', 'ua-backup-pro'); ?>
                                                </option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="keep_backups">
                                                <?php echo esc_html__('Keep Backups', 'ua-backup-pro'); ?>
                                            </label>
                                        </th>
                                        <td>
                                            <input type="number" name="keep_backups" id="keep_backups" 
                                                   value="<?php echo esc_attr($settings['keep_backups'] ?? 5); ?>" 
                                                   min="1" max="50">
                                            <p class="description">
                                                <?php echo esc_html__('Number of backups to keep. Older backups will be automatically deleted.', 'ua-backup-pro'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="auto_backup_enabled">
                                                <?php echo esc_html__('Enable Auto Backup', 'ua-backup-pro'); ?>
                                            </label>
                                        </th>
                                        <td>
                                            <input type="checkbox" name="auto_backup_enabled" id="auto_backup_enabled" 
                                                   <?php checked(isset($settings['auto_backup_enabled']) && $settings['auto_backup_enabled']); ?>>
                                            <p class="description">
                                                <?php echo esc_html__('Enable automatic backups according to the schedule above.', 'ua-backup-pro'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="email_notifications">
                                                <?php echo esc_html__('Email Notifications', 'ua-backup-pro'); ?>
                                            </label>
                                        </th>
                                        <td>
                                            <input type="checkbox" name="email_notifications" id="email_notifications" 
                                                   <?php checked(isset($settings['email_notifications']) && $settings['email_notifications']); ?>>
                                            <p class="description">
                                                <?php echo esc_html__('Send email notifications after each backup.', 'ua-backup-pro'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="notification_email">
                                                <?php echo esc_html__('Notification Email', 'ua-backup-pro'); ?>
                                            </label>
                                        </th>
                                        <td>
                                            <input type="email" name="notification_email" id="notification_email" 
                                                   value="<?php echo esc_attr($settings['notification_email'] ?? get_option('admin_email')); ?>">
                                        </td>
                                    </tr>
                                </table>
                                
                                <p class="submit">
                                    <button type="submit" class="button button-primary">
                                        <?php echo esc_html__('Save Settings', 'ua-backup-pro'); ?>
                                    </button>
                                </p>
                            </form>
                        </div>
                    </div>
                    
                    <div class="ua-backup-pro-col ua-backup-pro-col-right">
                        <div class="ua-backup-pro-card">
                            <h2>
                                <?php echo esc_html__('Backups', 'ua-backup-pro'); ?>
                                <span class="ua-backup-pro-badge">
                                    <?php echo esc_html(count($backups)); ?>
                                </span>
                            </h2>
                            
                            <?php if (empty($backups)) : ?>
                                <p><?php echo esc_html__('No backups created yet.', 'ua-backup-pro'); ?></p>
                            <?php else : ?>
                                <div class="ua-backup-pro-list">
                                    <?php foreach (array_reverse($backups) as $backup) : ?>
                                        <div class="ua-backup-pro-item" data-id="<?php echo esc_attr($backup['id']); ?>">
                                            <div class="ua-backup-pro-item-info">
                                                <div class="ua-backup-pro-item-title">
                                                    <?php echo esc_html($backup['timestamp']); ?>
                                                    <span class="ua-backup-pro-item-type">
                                                        <?php echo esc_html__($backup['type'], 'ua-backup-pro'); ?>
                                                    </span>
                                                </div>
                                                <div class="ua-backup-pro-item-meta">
                                                    <?php echo $this->format_file_size($backup['size']); ?>
                                                    <span class="ua-backup-pro-item-date">
                                                        <?php echo esc_html(human_time_diff($backup['id'], time()) . ' ago'); ?>
                                                    </span>
                                                </div>
                                            </div>
                                            
                                            <div class="ua-backup-pro-item-actions">
                                                <?php if ($backup['files']) : ?>
                                                    <a href="<?php echo esc_url(add_query_arg(array(
                                                        'action' => 'ua_backup_pro_download_backup',
                                                        'backup_id' => $backup['id'],
                                                        'type' => 'files',
                                                        'nonce' => wp_create_nonce('ua_backup_pro_nonce')
                                                    ), admin_url('admin-ajax.php'))); ?>" 
                                                       class="button button-small">
                                                        <?php echo esc_html__('Files', 'ua-backup-pro'); ?>
                                                    </a>
                                                <?php endif; ?>
                                                
                                                <?php if ($backup['database']) : ?>
                                                    <a href="<?php echo esc_url(add_query_arg(array(
                                                        'action' => 'ua_backup_pro_download_backup',
                                                        'backup_id' => $backup['id'],
                                                        'type' => 'database',
                                                        'nonce' => wp_create_nonce('ua_backup_pro_nonce')
                                                    ), admin_url('admin-ajax.php'))); ?>" 
                                                       class="button button-small">
                                                        <?php echo esc_html__('Database', 'ua-backup-pro'); ?>
                                                    </a>
                                                <?php endif; ?>
                                                
                                                <button type="button" class="button button-small ua-backup-pro-restore" 
                                                        data-id="<?php echo esc_attr($backup['id']); ?>">
                                                    <?php echo esc_html__('Restore', 'ua-backup-pro'); ?>
                                                </button>
                                                <button type="button" class="button button-small ua-backup-pro-delete" 
                                                        data-id="<?php echo esc_attr($backup['id']); ?>">
                                                    <?php echo esc_html__('Delete', 'ua-backup-pro'); ?>
                                                </button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <style>
            .ua-backup-pro-wrap {
                max-width: 1200px;
                margin: 20px auto;
            }
            .ua-backup-pro-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 20px;
            }
            @media (max-width: 782px) {
                .ua-backup-pro-grid {
                    grid-template-columns: 1fr;
                }
            }
            .ua-backup-pro-card {
                background: #fff;
                border: 1px solid #ddd;
                border-radius: 4px;
                padding: 20px;
                margin-bottom: 20px;
            }
            .ua-backup-pro-card h2 {
                margin-top: 0;
                border-bottom: 1px solid #eee;
                padding-bottom: 10px;
            }
            .ua-backup-pro-actions {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
                margin: 15px 0;
            }
            .ua-backup-pro-actions .button {
                flex: 1;
                min-width: 120px;
                text-align: center;
            }
            .ua-backup-pro-progress {
                margin-top: 15px;
                padding: 10px;
                background: #f0f0f1;
                border-radius: 4px;
            }
            .ua-backup-pro-progress-bar {
                height: 20px;
                background: #2271b1;
                border-radius: 10px;
                transition: width 0.3s ease;
                width: 0%;
            }
            .ua-backup-pro-progress-text {
                display: block;
                text-align: center;
                margin-top: 5px;
            }
            .ua-backup-pro-badge {
                display: inline-block;
                background: #2271b1;
                color: #fff;
                border-radius: 50%;
                padding: 2px 8px;
                font-size: 12px;
                margin-left: 10px;
            }
            .ua-backup-pro-list {
                max-height: 600px;
                overflow-y: auto;
            }
            .ua-backup-pro-item {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 10px 0;
                border-bottom: 1px solid #eee;
                flex-wrap: wrap;
                gap: 10px;
            }
            .ua-backup-pro-item:last-child {
                border-bottom: none;
            }
            .ua-backup-pro-item-title {
                font-weight: 600;
            }
            .ua-backup-pro-item-type {
                display: inline-block;
                background: #f0f0f1;
                padding: 2px 8px;
                border-radius: 3px;
                font-size: 11px;
                margin-left: 5px;
            }
            .ua-backup-pro-item-meta {
                color: #666;
                font-size: 12px;
            }
            .ua-backup-pro-item-actions {
                display: flex;
                gap: 5px;
                flex-wrap: wrap;
            }
            .ua-backup-pro-item-actions .button {
                font-size: 12px;
                padding: 2px 10px;
            }
            .ua-backup-pro-item-actions .button.ua-backup-pro-delete {
                color: #dc3232;
                border-color: #dc3232;
            }
            .ua-backup-pro-item-actions .button.ua-backup-pro-delete:hover {
                background: #dc3232;
                color: #fff;
            }
            </style>
            
            <script>
            jQuery(document).ready(function($) {
                // Створення бекапу
                $('.ua-backup-pro-actions .button').on('click', function() {
                    var type = $(this).data('type') || 'full';
                    createBackup(type);
                });
                
                function createBackup(type) {
                    var $progress = $('.ua-backup-pro-progress');
                    var $bar = $progress.find('.ua-backup-pro-progress-bar');
                    var $text = $progress.find('.ua-backup-pro-progress-text');
                    
                    $progress.show();
                    $bar.css('width', '50%');
                    $text.text(ua_backup_pro.strings.creating_backup);
                    
                    $.ajax({
                        url: ua_backup_pro.ajax_url,
                        type: 'POST',
                        data: {
                            action: 'ua_backup_pro_create_backup',
                            type: type,
                            nonce: ua_backup_pro.nonce
                        },
                        success: function(response) {
                            $bar.css('width', '100%');
                            if (response.success) {
                                $text.text(ua_backup_pro.strings.backup_created);
                                setTimeout(function() {
                                    location.reload();
                                }, 1500);
                            } else {
                                $text.text(response.data.message || ua_backup_pro.strings.backup_failed);
                            }
                        },
                        error: function() {
                            $bar.css('width', '100%');
                            $text.text(ua_backup_pro.strings.backup_failed);
                        }
                    });
                }
                
                // Видалення бекапу
                $('.ua-backup-pro-delete').on('click', function() {
                    if (!confirm(ua_backup_pro.strings.confirm_delete)) {
                        return;
                    }
                    
                    var $item = $(this).closest('.ua-backup-pro-item');
                    var id = $(this).data('id');
                    
                    $.ajax({
                        url: ua_backup_pro.ajax_url,
                        type: 'POST',
                        data: {
                            action: 'ua_backup_pro_delete_backup',
                            backup_id: id,
                            nonce: ua_backup_pro.nonce
                        },
                        success: function(response) {
                            if (response.success) {
                                $item.fadeOut(300, function() {
                                    $(this).remove();
                                    if ($('.ua-backup-pro-item').length === 0) {
                                        location.reload();
                                    }
                                });
                            } else {
                                alert(response.data.message || 'Failed to delete backup.');
                            }
                        }
                    });
                });
                
                // Відновлення бекапу
                $('.ua-backup-pro-restore').on('click', function() {
                    if (!confirm(ua_backup_pro.strings.confirm_restore)) {
                        return;
                    }
                    
                    var id = $(this).data('id');
                    var $button = $(this);
                    $button.text('Restoring...').prop('disabled', true);
                    
                    $.ajax({
                        url: ua_backup_pro.ajax_url,
                        type: 'POST',
                        data: {
                            action: 'ua_backup_pro_restore_backup',
                            backup_id: id,
                            nonce: ua_backup_pro.nonce
                        },
                        success: function(response) {
                            if (response.success) {
                                alert(response.data.message || 'Backup restored successfully!');
                            } else {
                                alert(response.data.message || 'Failed to restore backup.');
                            }
                        },
                        error: function() {
                            alert('Failed to restore backup.');
                        },
                        complete: function() {
                            $button.text('Restore').prop('disabled', false);
                        }
                    });
                });
                
                // Збереження налаштувань
                $('#ua-backup-pro-settings-form').on('submit', function(e) {
                    e.preventDefault();
                    
                    var $form = $(this);
                    var $submit = $form.find('.button-primary');
                    var originalText = $submit.text();
                    
                    $submit.text('Saving...').prop('disabled', true);
                    
                    $.ajax({
                        url: ua_backup_pro.ajax_url,
                        type: 'POST',
                        data: {
                            action: 'ua_backup_pro_schedule_backup',
                            frequency: $('#backup_frequency').val(),
                            keep_backups: $('#keep_backups').val(),
                            auto_backup_enabled: $('#auto_backup_enabled').is(':checked') ? 1 : 0,
                            email_notifications: $('#email_notifications').is(':checked') ? 1 : 0,
                            notification_email: $('#notification_email').val(),
                            nonce: ua_backup_pro.nonce
                        },
                        success: function(response) {
                            if (response.success) {
                                alert(response.data.message || 'Settings saved successfully!');
                            } else {
                                alert(response.data.message || 'Failed to save settings.');
                            }
                        },
                        complete: function() {
                            $submit.text(originalText).prop('disabled', false);
                        }
                    });
                });
            });
            </script>
            <?php
        }
        
        /**
         * Рендерить сторінку налаштувань (ДОДАНО)
         */
        public function render_settings_page() {
            ?>
            <div class="wrap">
                <h1><?php echo esc_html__('UA Backup Pro Settings', 'ua-backup-pro'); ?></h1>
                <p><?php echo esc_html__('Settings page for UA Backup Pro plugin.', 'ua-backup-pro'); ?></p>
                
                <div class="card">
                    <h2><?php echo esc_html__('System Status', 'ua-backup-pro'); ?></h2>
                    <ul>
                        <li><strong><?php echo esc_html__('Plugin Version:', 'ua-backup-pro'); ?></strong> <?php echo esc_html(UA_BACKUP_PRO_VERSION); ?></li>
                        <li><strong><?php echo esc_html__('Backup Directory:', 'ua-backup-pro'); ?></strong> <?php echo esc_html(UA_BACKUP_PRO_PATH); ?></li>
                        <li><strong><?php echo esc_html__('PHP Version:', 'ua-backup-pro'); ?></strong> <?php echo esc_html(phpversion()); ?></li>
                        <li><strong><?php echo esc_html__('WordPress Version:', 'ua-backup-pro'); ?></strong> <?php echo esc_html(get_bloginfo('version')); ?></li>
                        <li><strong><?php echo esc_html__('Site Language:', 'ua-backup-pro'); ?></strong> <?php echo esc_html(get_locale()); ?></li>
                        <li><strong><?php echo esc_html__('Plugin Language:', 'ua-backup-pro'); ?></strong> <?php echo esc_html(ua_backup_pro_get_locale()); ?></li>
                    </ul>
                </div>
                
                <div class="card">
                    <h2><?php echo esc_html__('Support', 'ua-backup-pro'); ?></h2>
                    <p>
                        <?php echo esc_html__('For support, please contact:', 'ua-backup-pro'); ?>
                        <a href="mailto:portall.mail@gmail.com">portall.mail@gmail.com</a>
                    </p>
                    <p>
                        <?php echo esc_html__('Plugin URL:', 'ua-backup-pro'); ?>
                        <a href="https://uaserver.pp.ua/product/ua-backup/" target="_blank">
                            https://uaserver.pp.ua/product/ua-backup/
                        </a>
                    </p>
                    <p>
                        <?php echo esc_html__('GitHub Repository:', 'ua-backup-pro'); ?>
                        <a href="https://github.com/portallcomua/ua-backup-pro" target="_blank">
                            portallcomua/ua-backup-pro
                        </a>
                    </p>
                </div>
            </div>
            <?php
        }
    }
}

// ============================================================
// 5. ЗАПУСК ПЛАГІНА (ДОПРАЦЬОВАНО)
// ============================================================
/**
 * Ініціалізація плагіна
 * 
 * @since 1.0.0
 */
function ua_backup_pro_init() {
    if (defined('UA_BACKUP_PRO_RUNNING')) {
        return;
    }
    define('UA_BACKUP_PRO_RUNNING', true);
    
    UA_Backup_Pro::get_instance();
}

// Запускаємо плагін
ua_backup_pro_init();
