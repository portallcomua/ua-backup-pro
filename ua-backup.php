<?php
/*
 * Plugin Name: UA Backup Pro
 * Plugin URI:  https://uaserver.pp.ua
 * Description: Повна автоматизація резервного копіювання від UAServer. Довічна ліцензія всього за 599 грн (або еквівалент в USD). Оплата підтримується тільки через PayPal.
 * Version:     1.0.0
 * Author:      UAServer
 * Author URI:  https://uaserver.pp.ua
 * License:     GPLv2 or later
 * Text Domain: ua-backup
 * Update URI:  false
 */

if (!defined('ABSPATH')) {
    exit;
}

// 1. КЛАС АВТОМАТИЧНОГО ОНОВЛЕННЯ З GITHUB (Вбудований, без зовнішніх залежностей)
class UABackupProUpdater {
    private $plugin_file;
    private $slug;
    private $repo = 'portallcomua/ua-backup-pro'; // Ваш PRO репозиторій

    public function __construct($file) {
        $this->plugin_file = plugin_basename($file);
        $this->slug = dirname($this->plugin_file);
        
        add_filter('site_transient_update_plugins', [$this, 'check_update']);
        add_filter('plugins_api', [$this, 'plugin_popup_info'], 20, 3);
    }

    public function check_update($transient) {
        if (empty($transient->checked)) return $transient;

        $remote = wp_remote_get("https://github.com{$this->repo}/releases/latest", [
            'headers' => ['User-Agent' => 'WordPress-UA-Backup-Pro']
        ]);

        if (!is_wp_error($remote) && wp_remote_retrieve_response_code($remote) == 200) {
            $data = json_decode(wp_remote_retrieve_body($remote));
            $version = ltrim($data->tag_name, 'v');

            if (version_compare($transient->checked[$this->plugin_file], $version, '<')) {
                $obj = new stdClass();
                $obj->slug = $this->slug;
                $obj->plugin = $this->plugin_file;
                $obj->new_version = $version;
                $obj->url = "https://github.com/{$this->repo}";
                $obj->package = $data->zipball_url;
                $transient->response[$this->plugin_file] = $obj;
            }
        }
        return $transient;
    }

    public function plugin_popup_info($res, $action, $args) {
        if ($action !== 'plugin_information' || $args->slug !== $this->slug) return $res;

        $remote = wp_remote_get("https://github.com{$this->repo}/releases/latest", [
            'headers' => ['User-Agent' => 'WordPress-UA-Backup-Pro']
        ]);

        if (!is_wp_error($remote) && wp_remote_retrieve_response_code($remote) == 200) {
            $data = json_decode(wp_remote_retrieve_body($remote));
            $res = new stdClass();
            $res->name = 'UA Backup Pro';
            $res->slug = $this->slug;
            $res->version = ltrim($data->tag_name, 'v');
            $res->author = 'UAServer';
            $res->homepage = 'https://uaserver.pp.ua';
            $res->sections = [
                'description' => 'Автоматичне резервне копіювання сайту від UAServer.',
                'changelog'   => $data->body
            ];
        }
        return $res;
    }
}
new UABackupProUpdater(__FILE__);

// 2. ДИНАМІЧНЕ ПЕРЕМИКАННЯ МОВИ (UA / EN)
add_action('plugins_loaded', 'uab_load_textdomain');
function uab_load_textdomain() {
    $locale = determine_locale();
    if ($locale !== 'uk') {
        unload_textdomain('ua-backup');
        load_textdomain('ua-backup', plugin_dir_path(__FILE__) . 'languages/ua-backup-en_US.mo');
    } else {
        load_plugin_textdomain('ua-backup', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }
}

// 3. ІНТЕГРАЦІЯ В МЕНЮ "UAServer plugins"
add_action('admin_menu', 'uab_register_sub_menu', 20);
function uab_register_sub_menu() {
    add_submenu_page(
        'uaserver-plugins',              
        'UA Backup',                     
        'UA Backup',                     
        'manage_options',                
        'ua-backup',                     
        'uab_render_admin_page'          
    );
}

function uab_render_admin_page() {
    $license_key = get_option('uab_license_key', '');
    $is_pro_active = !empty($license_key); 

    $current_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'backup';
    
    $tabs = [
        'backup' => __('Резервне копіювання', 'ua-backup')
    ];
    
    if ($is_pro_active) {
        $tabs['automation'] = __('Автоматизація (PRO)', 'ua-backup');
    } else {
        $tabs['license'] = __('Активація PRO', 'ua-backup');
    }

    echo '<div class="wrap"><h1>UA Backup Pro</h1>';
    ?>
    <h2 class="nav-tab-wrapper" style="margin-bottom: 20px;">
        <?php foreach ($tabs as $tab_slug => $tab_title) : 
            $active_class = ($current_tab === $tab_slug) ? 'nav-tab-active' : '';
            $tab_url = admin_url('admin.php?page=ua-backup&tab=' . $tab_slug);
        ?>
            <a href="<?php echo esc_url($tab_url); ?>" class="nav-tab <?php echo esc_attr($active_class); ?>"><?php echo esc_html($tab_title); ?></a>
        <?php endforeach; ?>
    </h2>
    <?php

    if ($current_tab === 'backup') {
        echo '<div class="card"><h2>' . __('Створення резервної копії', 'ua-backup') . '</h2>';
        echo '<p>' . __('Тут розташовується ваш поточний стандартний функціонал створення бекапу.', 'ua-backup') . '</p></div>';
    } 
    elseif ($current_tab === 'automation' && $is_pro_active) {
        echo '<div class="card" style="border-left: 4px solid #46b450;"><h2>' . __('Налаштування автоматизації PRO', 'ua-backup') . '</h2>';
        echo '<p>' . __('Функціонал автоматичного створення копій за розкладом активовано.', 'ua-backup') . '</p></div>';
    } 
    elseif ($current_tab === 'license') {
        uab_render_license_page();
    }
    echo '</div>';
}

function uab_render_license_page() {
    if (isset($_POST['uab_save_license'])) {
        check_admin_referer('uab_license_nonce_action', 'uab_license_nonce_field');
        update_option('uab_license_key', sanitize_text_field($_POST['uab_license_text']));
        echo '<div class="updated notice is-dismissible"><p>Ліцензію успішно збережено! Перезавантажте сторінку для активації PRO-вкладок.</p></div>';
    }
    ?>
    <div class="card" style="max-width: 650px; margin-top: 20px; padding: 20px; background: #fff; border: 1px solid #ccd0d4;">
        <h2>ДОВІЧНА ЛІЦЕНЗІЯ UA Backup Pro</h2>
        <p>Вартість ліцензії: <strong style="color: #d54e21; font-size: 18px;">599 грн</strong> (або еквівалент в USD).</p>
        <p style="background: #f0f6fc; padding: 10px; border-left: 4px solid #11a0d2;">💡 <strong>Важливо:</strong> Оплата приймається виключно через систему <strong>PayPal</strong>.</p>
        <p><a href="https://uaserver.pp.ua" target="_blank" class="button button-primary button-large" style="background:#46b450; border-color:#34933b;">Придбати ліцензію на сторінці UAServer</a></p>
        <form method="post" action="">
            <?php wp_nonce_field('uab_license_nonce_action', 'uab_license_nonce_field'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="uab_license_text">Лицензійний ключ:</label></th>
                    <td><input type="text" id="uab_license_text" name="uab_license_text" class="regular-text" placeholder="ХХХХ-ХХХХ-ХХХХ-ХХХХ" /></td>
                </tr>
            </table>
            <input type="submit" name="uab_save_license" class="button button-secondary" value="Активувати Pro версію">
        </form>
    </div>
    <?php
}
