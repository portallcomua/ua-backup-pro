<?php
defined('ABSPATH') || exit;

/**
 * UA Backup PRO licensing bridge for UA Project Manager / Pay Box.
 * All product, Freemius and Privat Konvert settings remain on the central Pay Box.
 */
final class UA_Backup_Pro_License {
    private const API_BASE = 'https://uaserver.pp.ua/wp-json/upb/v1';
    private const SERVICE = 'ua-backup';

    public function __construct() {
        add_action('wp_ajax_uab_pro_refresh', [$this, 'ajax_refresh']);
        add_action('wp_ajax_uab_priv_request', [$this, 'ajax_priv_request']);
    }

    private static function buyer_email(): string {
        $email = sanitize_email((string) get_option('admin_email', ''));
        return is_email($email) ? $email : '';
    }

    private static function site_domain(): string {
        $host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        return strtolower((string) $host);
    }

    private static function get_json(string $path, array $query = []): array {
        $url = add_query_arg($query, self::API_BASE . '/' . ltrim($path, '/'));
        $response = wp_remote_get($url, [
            'timeout' => 12,
            'redirection' => 2,
            'headers' => ['Accept' => 'application/json', 'User-Agent' => 'UA-Backup-PRO/2.3.6'],
        ]);
        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || !is_array($data)) {
            return ['error' => is_array($data) && !empty($data['message']) ? sanitize_text_field($data['message']) : 'Pay Box не відповідає або послугу не налаштовано.'];
        }
        return $data;
    }

    public static function service_data(): array {
        $email = self::buyer_email();
        $key = 'uab_pro_service_' . md5($email . '|' . determine_locale());
        $cached = get_transient($key);
        if (is_array($cached)) return $cached;
        $data = self::get_json('service', [
            'service' => self::SERVICE,
            'email' => $email,
            'locale' => determine_locale(),
        ]);
        if (empty($data['error'])) set_transient($key, $data, 5 * MINUTE_IN_SECONDS);
        return $data;
    }

    public static function status_data(bool $refresh = false): array {
        $email = self::buyer_email();
        $domain = self::site_domain();
        $key = 'uab_pro_status_' . md5($email . '|' . $domain);

        // Keep successful license checks for 15 minutes. The old 60-second
        // cache caused repeated remote requests during normal admin browsing.
        if (!$refresh) {
            $cached = get_transient($key);
            if (is_array($cached)) return $cached;
        }

        // Prevent a cache stampede when several WordPress requests arrive at
        // the same time (multiple tabs, parallel admin requests, etc.).
        $lock = $key . '_lock';
        if (!$refresh && !add_option($lock, time(), '', false)) {
            $started = (int) get_option($lock, 0);
            if ($started && (time() - $started) > 30) {
                delete_option($lock);
                add_option($lock, time(), '', false);
            } else {
                for ($attempt = 0; $attempt < 12; $attempt++) {
                    usleep(250000);
                    $cached = get_transient($key);
                    if (is_array($cached)) return $cached;
                    if (false === get_option($lock, false)) break;
                }
                $cached = get_transient($key);
                if (is_array($cached)) return $cached;
                if (false !== get_option($lock, false)) {
                    return ['error' => 'Перевірка ліцензії вже виконується. Спробуйте оновити сторінку трохи пізніше.'];
                }
                if (!add_option($lock, time(), '', false)) {
                    return ['error' => 'Перевірка ліцензії вже виконується.'];
                }
            }
        }

        try {
            $data = self::get_json('status', [
                'service' => self::SERVICE,
                'email' => $email,
                'domain' => $domain,
            ]);
            // Cache errors briefly too, so an unavailable API cannot be hit
            // repeatedly by every page request.
            set_transient($key, $data, empty($data['error']) ? 15 * MINUTE_IN_SECONDS : 2 * MINUTE_IN_SECONDS);
            return $data;
        } finally {
            if (!$refresh) delete_option($lock);
        }
    }

    public static function is_active(): bool {
        $status = self::status_data();
        return !empty($status['premium']) && in_array((string) ($status['state'] ?? ''), ['active', 'unlimited'], true);
    }

    public static function render_upgrade_box(): void {
        static $rendered = false;
        if ($rendered || !current_user_can('manage_options')) return;
        $rendered = true;
        $service = self::service_data();
        $email = self::buyer_email();
        $active = self::is_active();
        $nonce = wp_create_nonce('uab_pro_payment');
        ?>
        <section style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;border-radius:8px;padding:18px 22px;margin:20px 0">
            <h2 style="margin-top:0">UA Backup PRO</h2>
            <p>PRO відкриває наявну функцію оновлення сайту на хостингу з локальної копії. Створення ZIP та відновлення з архіву залишаються доступними у Free.</p>
            <p>Ліцензія перевіряється автоматично за email адміністратора та доменом цього сайту: <code><?php echo esc_html(self::site_domain()); ?></code>.</p>
            <p><button type="button" class="button" id="uab-pro-check">Перевірити активацію</button></p>
            <div id="uab-pro-message" role="status" aria-live="polite" style="margin:8px 0"></div>
            <?php if (!empty($service['enabled']) && !empty($service['checkout_url'])): ?>
                <p><a class="button button-primary" href="<?php echo esc_url($service['checkout_url']); ?>" target="_blank" rel="noopener noreferrer">Придбати PRO через Freemius</a></p>
            <?php endif; ?>
            <?php if (!empty($service['enabled']) && !empty($service['privat_enabled'])): ?>
                <hr>
                <h3>Оплата через Приват Конверт</h3>
                <?php if (($service['privat_identity'] ?? 'email') === 'domain'): ?>
                    <p><label for="uab-priv-identity">Домен для активації</label><br><input type="text" id="uab-priv-identity" class="regular-text" value="<?php echo esc_attr(self::site_domain()); ?>"></p>
                <?php else: ?>
                    <p><label for="uab-priv-identity">Email для активації</label><br><input type="email" id="uab-priv-identity" class="regular-text" value="<?php echo esc_attr($email ?: get_option('admin_email')); ?>"></p>
                <?php endif; ?>
                <?php if (!empty($service['privat_block_russian'])): ?>
                    <p><label for="uab-priv-crimea">Підтвердіть відповідь на контрольне запитання</label><br><input type="text" id="uab-priv-crimea" class="regular-text" autocomplete="off" placeholder="Ваша відповідь"></p>
                <?php endif; ?>
                <p><button type="button" class="button" id="uab-priv-request">Підготувати оплату через Приват Конверт</button></p>
                <div id="uab-priv-result" aria-live="polite"></div>
            <?php endif; ?>
            <?php if (!empty($service['error'])): ?>
                <p class="notice notice-warning inline"><strong>Оплата тимчасово недоступна:</strong> <?php echo esc_html($service['error']); ?></p>
            <?php elseif (empty($service['enabled'])): ?>
                <p class="notice notice-warning inline">Послуга UA Backup вимкнена в Pay Box. Увімкніть її в налаштуваннях послуги.</p>
            <?php elseif (empty($service['checkout_url']) && empty($service['privat_enabled'])): ?>
                <p class="notice notice-warning inline">Для UA Backup ще не ввімкнено жодного способу оплати.</p>
            <?php endif; ?>
        </section>
        <script>
        (function(){
            const nonce=<?php echo wp_json_encode($nonce); ?>;
            const message=document.getElementById('uab-pro-message');
            async function post(data){
                const body=new URLSearchParams(Object.assign({nonce:nonce},data));
                const response=await fetch(ajaxurl,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString(),credentials:'same-origin'});
                return response.json();
            }
            const check=document.getElementById('uab-pro-check');
            if(check)check.addEventListener('click',async function(){
                check.disabled=true;message.textContent='Перевіряємо ліцензію...';
                try{
                    const result=await post({action:'uab_pro_refresh'});
                    if(!result.success)throw new Error(result.data&&result.data.message?result.data.message:'Не вдалося перевірити ліцензію.');
                    message.textContent=result.data.active?'PRO активовано. Оновлюємо сторінку...':(result.data.message||'Активну ліцензію не знайдено.');
                    if(result.data.active)window.location.reload();
                }catch(error){message.textContent=error.message||'Помилка з’єднання з Pay Box.';}
                finally{check.disabled=false;}
            });
            const privat=document.getElementById('uab-priv-request');
            if(privat)privat.addEventListener('click',async function(){
                const resultBox=document.getElementById('uab-priv-result');
                privat.disabled=true;resultBox.textContent='Створюємо заявку...';
                try{
                    const result=await post({
                        action:'uab_priv_request',
                        identity:document.getElementById('uab-priv-identity').value,
                        email:'',
                        crimea:(document.getElementById('uab-priv-crimea')||{}).value||''
                    });
                    if(!result.success)throw new Error(result.data&&result.data.message?result.data.message:'Не вдалося створити заявку.');
                    const d=result.data;
                    resultBox.textContent=d.notice||'Заявку створено.';
                    if(d.payee){const p=document.createElement('p');p.textContent='Отримувач: '+d.payee;resultBox.appendChild(p);}
                    if(d.details){const p=document.createElement('p');p.textContent=d.details;resultBox.appendChild(p);}
                    if(d.comment){const p=document.createElement('p');p.textContent='Коментар до платежу: ';const code=document.createElement('code');code.textContent=d.comment;p.appendChild(code);resultBox.appendChild(p);const copy=document.createElement('button');copy.type='button';copy.className='button';copy.textContent='Скопіювати коментар';copy.addEventListener('click',()=>navigator.clipboard.writeText(d.comment));resultBox.appendChild(copy);}
                    if(d.payment_url){const p=document.createElement('p');const a=document.createElement('a');a.href=d.payment_url;a.target='_blank';a.rel='noopener noreferrer';a.className='button button-primary';a.textContent='Відкрити Приват Конверт';p.appendChild(a);resultBox.appendChild(p);}
                }catch(error){resultBox.textContent=error.message||'Помилка з’єднання з Pay Box.';}
                finally{privat.disabled=false;}
            });
        })();
        </script>
        <?php
    }

    public function ajax_refresh(): void {
        check_ajax_referer('uab_pro_payment', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Недостатньо прав.'], 403);
        $email = self::buyer_email();
        delete_transient('uab_pro_status_' . md5($email . '|' . self::site_domain()));
        $status = self::status_data(true);
        wp_send_json_success([
            'active' => !empty($status['premium']) && in_array((string) ($status['state'] ?? ''), ['active', 'unlimited'], true),
            'message' => !empty($status['error']) ? $status['error'] : 'Перевірку завершено.',
        ]);
    }

    public function ajax_priv_request(): void {
        check_ajax_referer('uab_pro_payment', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Недостатньо прав.'], 403);
        $identity = sanitize_text_field(wp_unslash($_POST['identity'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $crimea = sanitize_text_field(wp_unslash($_POST['crimea'] ?? ''));
        if ($email && !is_email($email)) wp_send_json_error(['message' => 'Вкажіть коректний email.'], 400);
        $response = wp_remote_post(self::API_BASE . '/privat/request', [
            'timeout' => 15,
            'headers' => ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'User-Agent' => 'UA-Backup-PRO/2.3.6'],
            'body' => wp_json_encode([
                'service' => self::SERVICE,
                'identity' => $identity,
                'email' => $email,
                'crimea' => $crimea,
            ]),
        ]);
        if (is_wp_error($response)) wp_send_json_error(['message' => $response->get_error_message()], 502);
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || !is_array($data) || empty($data['ok'])) {
            $message = is_array($data) && !empty($data['message']) ? sanitize_text_field($data['message']) : 'Pay Box не зміг створити заявку.';
            wp_send_json_error(['message' => $message], $code >= 400 ? $code : 502);
        }
        wp_send_json_success($data);
    }
}
