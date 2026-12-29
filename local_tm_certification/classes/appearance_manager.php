<?php
/**
 * AICC appearance / Design System settings (plugin-scoped).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class appearance_manager {

    const CONFIG_KEY = 'appearance_settings';
    const CONFIG_PREV = 'appearance_settings_prev';

    /**
     * Deployed self-hosted fonts only (see styles/fonts.css + fonts/).
     *
     * @return array<string,array{weights:int[],roles:string[]}>
     */
    public static function font_catalog(): array {
        return [
            'Noto Sans TC' => [
                'weights' => [400, 500, 700],
                'roles' => ['zh', 'en', 'num'],
            ],
            'Geist' => [
                'weights' => [400, 500, 600, 700],
                'roles' => ['en', 'num'],
            ],
            'Geist Mono' => [
                'weights' => [400, 500],
                'roles' => ['mono', 'num'],
            ],
        ];
    }

    /**
     * Font family options for a role (zh|en|num|mono).
     *
     * @param string $role
     * @return string[]
     */
    public static function font_options_for_role(string $role): array {
        $out = [];
        foreach (self::font_catalog() as $family => $meta) {
            if (in_array($role, $meta['roles'], true)) {
                $out[$family] = $family;
            }
        }
        return $out;
    }

    /**
     * @param string $family
     * @return int[]
     */
    public static function font_weights_for(string $family): array {
        $catalog = self::font_catalog();
        if (!isset($catalog[$family])) {
            return [400, 500, 700];
        }
        return $catalog[$family]['weights'];
    }

    /**
     * Catalog payload for admin JS (weights + role maps).
     *
     * @return array{families:array,roles:array}
     */
    public static function font_catalog_for_js(): array {
        $families = [];
        foreach (self::font_catalog() as $name => $meta) {
            $families[$name] = ['weights' => $meta['weights']];
        }
        return [
            'families' => $families,
            'roles' => [
                'zh' => array_keys(self::font_options_for_role('zh')),
                'en' => array_keys(self::font_options_for_role('en')),
                'num' => array_keys(self::font_options_for_role('num')),
                'mono' => array_keys(self::font_options_for_role('mono')),
            ],
        ];
    }

    /**
     * Factory defaults matching Dashboard V2 baseline.
     *
     * @return array<string,mixed>
     */
    public static function defaults(): array {
        return [
            'font_zh' => 'Noto Sans TC',
            'font_en' => 'Geist',
            'font_num' => 'Geist',
            'font_mono' => 'Geist Mono',
            'font_size_base' => 16,
            'font_weight_body' => 400,
            'font_weight_bold' => 700,
            'color_primary' => '#005f7e',
            'color_primary_mid' => '#0a7a9c',
            'color_accent' => '#74b42a',
            'color_frame' => '#0b1c24',
            'color_work' => '#e4eaee',
            'color_ink' => '#102028',
            'color_muted' => '#4f646e',
            'sidebar_width' => 248,
            'sidebar_collapsed_default' => 0,
            'content_max_width' => 0,
            'radius' => 10,
            'shadow' => 'medium',
            'density' => 'comfortable',
            'motion_enabled' => 1,
            'motion_ms' => 280,
            'brand_mark' => 'AICC',
            'brand_sub' => 'TM Academy 檢定',
            'brand_eyebrow' => 'AICC 檢定平台',
            'logo_dataurl' => '',
            'dash_certs_enabled' => 1,
            'dash_certs_thumb_width' => 220,
            // Phase 9 login appearance (isolated from dashboard layout tokens).
            'login_footer_text' => '',
            'login_privacy_url' => '',
            'login_contact_url' => '',
            'login_bg_dataurl' => '',
            // login_logo_* is the TC Logo. login_logo_tm_* is an independent TM Logo.
            'login_logo_dataurl' => '',
            'login_logo_height' => 72,
            'login_logo_tm_dataurl' => '',
            'login_logo_tm_height' => 72,
            'login_bg_size' => 'cover',
            'login_bg_position' => 'center',
            'login_bg_overlay' => 45,
            'login_bg_color' => '#0b1c24',
            'login_bg_gradient_to' => '#0a7a9c',
            'login_brand_mark' => '',
            'login_brand_sub' => '',
            'login_brand_eyebrow' => '',
            'login_heading' => '',
            'login_card_align' => 'center',
            'login_card_width' => 400,
            'login_card_radius' => 12,
            'login_card_shadow' => 'medium',
            'login_card_bg' => '#ffffff',
            'login_motion_enabled' => 1,
            'login_has_logo_file' => 0,
            'login_has_logo_tm_file' => 0,
            'login_has_bg_file' => 0,
            'favicon_has_file' => 0,
        ];
    }

    /** Public brand file areas (guest-readable via pluginfile). */
    const FILEAREA_LOGIN_LOGO = 'login_logo';
    const FILEAREA_LOGIN_LOGO_TM = 'login_logo_tm';
    const FILEAREA_LOGIN_BG = 'login_bg';
    const FILEAREA_FAVICON = 'favicon';
    const LOGIN_FILE_ITEMID = 1;
    const LOGIN_LOGO_MAX_BYTES = 512000;
    const LOGIN_BG_MAX_BYTES = 1572864;
    const FAVICON_MAX_BYTES = 262144;

    /**
     * @return array<string,mixed>
     */
    public static function get_settings(): array {
        $raw = get_config('local_tm_certification', self::CONFIG_KEY);
        $defaults = self::defaults();
        if ($raw === false || $raw === null || $raw === '') {
            return $defaults;
        }
        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        $merged = array_merge($defaults, $decoded);
        return self::sanitize($merged, false);
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function get_previous_settings() {
        $raw = get_config('local_tm_certification', self::CONFIG_PREV);
        if ($raw === false || $raw === null || $raw === '') {
            return null;
        }
        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        return self::sanitize(array_merge(self::defaults(), $decoded), false);
    }

    /**
     * Validate + persist. Backs up current into PREV before overwrite.
     *
     * @param array $input
     * @return array{ok:bool,settings:array,errors:string[]}
     */
    public static function save_settings(array $input): array {
        $current = self::get_settings();
        // Preserve binary/media fields when the form omits them (unless clear flags set).
        if (empty($input['logo_clear']) && trim((string)($input['logo_dataurl'] ?? '')) === '') {
            $input['logo_dataurl'] = $current['logo_dataurl'];
        }
        if (empty($input['login_logo_clear']) && trim((string)($input['login_logo_dataurl'] ?? '')) === '') {
            $input['login_logo_dataurl'] = $current['login_logo_dataurl'];
        }
        if (empty($input['login_logo_tm_clear']) && trim((string)($input['login_logo_tm_dataurl'] ?? '')) === '') {
            $input['login_logo_tm_dataurl'] = $current['login_logo_tm_dataurl'];
        }
        if (empty($input['login_bg_clear']) && trim((string)($input['login_bg_dataurl'] ?? '')) === '') {
            $input['login_bg_dataurl'] = $current['login_bg_dataurl'];
        }
        if (!array_key_exists('login_has_logo_file', $input)) {
            $input['login_has_logo_file'] = $current['login_has_logo_file'];
        }
        if (!array_key_exists('login_has_logo_tm_file', $input)) {
            $input['login_has_logo_tm_file'] = $current['login_has_logo_tm_file'];
        }
        if (!array_key_exists('login_has_bg_file', $input)) {
            $input['login_has_bg_file'] = $current['login_has_bg_file'];
        }
        if (!array_key_exists('favicon_has_file', $input)) {
            $input['favicon_has_file'] = $current['favicon_has_file'];
        }

        $sanitized = self::sanitize($input, true);
        $errors = $sanitized['_errors'] ?? [];
        unset($sanitized['_errors']);

        // File uploads (Moodle file API) — after sanitize so invalid fields are already clamped.
        $fileresult = self::process_login_uploads($input, $sanitized);
        $sanitized = $fileresult['settings'];
        $errors = array_merge($errors, $fileresult['errors']);
        $faviconresult = self::process_favicon_upload($input, $sanitized);
        $sanitized = $faviconresult['settings'];
        $errors = array_merge($errors, $faviconresult['errors']);

        set_config(self::CONFIG_PREV, json_encode($current), 'local_tm_certification');
        set_config(self::CONFIG_KEY, json_encode($sanitized), 'local_tm_certification');
        return [
            'ok' => empty($errors),
            'settings' => $sanitized,
            'errors' => $errors,
        ];
    }

    /**
     * Restore factory defaults (backs up current first).
     *
     * @return array<string,mixed>
     */
    public static function reset_to_defaults(): array {
        $current = self::get_settings();
        set_config(self::CONFIG_PREV, json_encode($current), 'local_tm_certification');
        $defaults = self::defaults();
        self::delete_login_area(self::FILEAREA_LOGIN_LOGO);
        self::delete_login_area(self::FILEAREA_LOGIN_LOGO_TM);
        self::delete_login_area(self::FILEAREA_LOGIN_BG);
        self::delete_login_area(self::FILEAREA_FAVICON);
        set_config(self::CONFIG_KEY, json_encode($defaults), 'local_tm_certification');
        return $defaults;
    }

    /**
     * Restore previous snapshot if present.
     *
     * @return array{ok:bool,settings:array}
     */
    public static function restore_previous(): array {
        $prev = self::get_previous_settings();
        if ($prev === null) {
            return ['ok' => false, 'settings' => self::get_settings()];
        }
        $current = self::get_settings();
        set_config(self::CONFIG_PREV, json_encode($current), 'local_tm_certification');
        set_config(self::CONFIG_KEY, json_encode($prev), 'local_tm_certification');
        return ['ok' => true, 'settings' => $prev];
    }

    /**
     * @param array $input
     * @param bool $collecterrors
     * @return array<string,mixed>
     */
    public static function sanitize(array $input, bool $collecterrors = false): array {
        $d = self::defaults();
        $out = $d;
        $errors = [];

        $out['font_zh'] = self::clamp_font_family($input['font_zh'] ?? $d['font_zh'], 'zh', (string)$d['font_zh'], $collecterrors, $errors);
        $out['font_en'] = self::clamp_font_family($input['font_en'] ?? $d['font_en'], 'en', (string)$d['font_en'], $collecterrors, $errors);
        $out['font_num'] = self::clamp_font_family($input['font_num'] ?? $d['font_num'], 'num', (string)$d['font_num'], $collecterrors, $errors);
        $out['font_mono'] = self::clamp_font_family($input['font_mono'] ?? $d['font_mono'], 'mono', (string)$d['font_mono'], $collecterrors, $errors);

        $out['font_size_base'] = self::clamp_int($input['font_size_base'] ?? $d['font_size_base'], 12, 22, (int)$d['font_size_base']);
        $bodyweights = self::font_weights_for($out['font_zh']);
        $boldweights = self::font_weights_for($out['font_en']);
        $out['font_weight_body'] = self::clamp_weight_to_list($input['font_weight_body'] ?? $d['font_weight_body'], $bodyweights, (int)$d['font_weight_body']);
        $out['font_weight_bold'] = self::clamp_weight_to_list($input['font_weight_bold'] ?? $d['font_weight_bold'], $boldweights, (int)$d['font_weight_bold']);

        foreach (['color_primary', 'color_primary_mid', 'color_accent', 'color_frame', 'color_work', 'color_ink', 'color_muted'] as $ck) {
            $val = isset($input[$ck]) ? (string)$input[$ck] : (string)$d[$ck];
            if (!self::is_hex_color($val)) {
                if ($collecterrors) {
                    $errors[] = $ck;
                }
                $val = (string)$d[$ck];
            }
            $out[$ck] = strtolower($val);
        }

        $out['sidebar_width'] = self::clamp_int($input['sidebar_width'] ?? $d['sidebar_width'], 200, 320, (int)$d['sidebar_width']);
        $out['sidebar_collapsed_default'] = !empty($input['sidebar_collapsed_default']) ? 1 : 0;
        $out['content_max_width'] = self::clamp_int($input['content_max_width'] ?? $d['content_max_width'], 0, 1600, (int)$d['content_max_width']);
        $out['radius'] = self::clamp_int($input['radius'] ?? $d['radius'], 0, 20, (int)$d['radius']);

        $shadow = (string)($input['shadow'] ?? $d['shadow']);
        if (!in_array($shadow, ['none', 'soft', 'medium'], true)) {
            $shadow = (string)$d['shadow'];
            if ($collecterrors) {
                $errors[] = 'shadow';
            }
        }
        $out['shadow'] = $shadow;

        $density = (string)($input['density'] ?? $d['density']);
        if (!in_array($density, ['compact', 'comfortable'], true)) {
            $density = (string)$d['density'];
            if ($collecterrors) {
                $errors[] = 'density';
            }
        }
        $out['density'] = $density;

        $out['motion_enabled'] = !empty($input['motion_enabled']) ? 1 : 0;
        $out['motion_ms'] = self::clamp_int($input['motion_ms'] ?? $d['motion_ms'], 0, 800, (int)$d['motion_ms']);

        $out['brand_mark'] = self::clamp_string($input['brand_mark'] ?? $d['brand_mark'], 40, (string)$d['brand_mark']);
        $out['brand_sub'] = self::clamp_string($input['brand_sub'] ?? $d['brand_sub'], 80, (string)$d['brand_sub']);
        $out['brand_eyebrow'] = self::clamp_string($input['brand_eyebrow'] ?? $d['brand_eyebrow'], 80, (string)$d['brand_eyebrow']);

        // Preserve existing dashboard logo unless a new data URL or clear flag is supplied.
        $prevlogo = (string)($d['logo_dataurl'] ?? '');
        if (!empty($input['logo_clear'])) {
            $out['logo_dataurl'] = '';
        } else {
            $logo = isset($input['logo_dataurl']) ? trim((string)$input['logo_dataurl']) : '';
            if ($logo === '') {
                $out['logo_dataurl'] = $prevlogo;
            } else if (strpos($logo, 'data:image/') !== 0 || strlen($logo) > 200000) {
                if ($collecterrors) {
                    $errors[] = 'logo_dataurl';
                }
                $out['logo_dataurl'] = $prevlogo;
            } else {
                $out['logo_dataurl'] = $logo;
            }
        }

        // Phase 8: dashboard "My certificates" gallery.
        if (array_key_exists('dash_certs_enabled', $input)) {
            $out['dash_certs_enabled'] = !empty($input['dash_certs_enabled']) ? 1 : 0;
        } else {
            $out['dash_certs_enabled'] = !empty($d['dash_certs_enabled']) ? 1 : 0;
        }
        $out['dash_certs_thumb_width'] = self::clamp_int(
            $input['dash_certs_thumb_width'] ?? $d['dash_certs_thumb_width'],
            120,
            480,
            (int)$d['dash_certs_thumb_width']
        );

        // Empty footer allowed (login.php falls back to brand + year).
        if (array_key_exists('login_footer_text', $input)) {
            $ft = trim((string)$input['login_footer_text']);
            if ($ft === '') {
                $out['login_footer_text'] = '';
            } else {
                $out['login_footer_text'] = self::clamp_string($ft, 200, '');
            }
        } else {
            $out['login_footer_text'] = (string)($d['login_footer_text'] ?? '');
        }

        $out['login_privacy_url'] = self::clamp_http_url($input['login_privacy_url'] ?? $d['login_privacy_url'], $collecterrors, $errors);
        $out['login_contact_url'] = self::clamp_http_url($input['login_contact_url'] ?? $d['login_contact_url'], $collecterrors, $errors);

        $out['login_logo_dataurl'] = self::clamp_image_dataurl(
            $input['login_logo_dataurl'] ?? ($d['login_logo_dataurl'] ?? ''),
            200000,
            !empty($input['login_logo_clear']),
            $collecterrors,
            $errors,
            'login_logo_dataurl'
        );
        $out['login_bg_dataurl'] = self::clamp_image_dataurl(
            $input['login_bg_dataurl'] ?? ($d['login_bg_dataurl'] ?? ''),
            400000,
            !empty($input['login_bg_clear']),
            $collecterrors,
            $errors,
            'login_bg_dataurl'
        );

        $out['login_logo_height'] = self::clamp_int($input['login_logo_height'] ?? $d['login_logo_height'], 40, 160, (int)$d['login_logo_height']);
        // F01: shared height for both logos (keep tm key in sync for older settings).
        $out['login_logo_tm_height'] = $out['login_logo_height'];
        $out['login_logo_tm_dataurl'] = self::clamp_image_dataurl(
            $input['login_logo_tm_dataurl'] ?? ($d['login_logo_tm_dataurl'] ?? ''),
            200000,
            !empty($input['login_logo_tm_clear']),
            $collecterrors,
            $errors,
            'login_logo_tm_dataurl'
        );
        $bgsize = (string)($input['login_bg_size'] ?? $d['login_bg_size']);
        if (!in_array($bgsize, ['cover', 'contain'], true)) {
            $bgsize = (string)$d['login_bg_size'];
            if ($collecterrors) {
                $errors[] = 'login_bg_size';
            }
        }
        $out['login_bg_size'] = $bgsize;
        $bgpos = (string)($input['login_bg_position'] ?? $d['login_bg_position']);
        if (!in_array($bgpos, ['center', 'top', 'bottom', 'left', 'right'], true)) {
            $bgpos = (string)$d['login_bg_position'];
            if ($collecterrors) {
                $errors[] = 'login_bg_position';
            }
        }
        $out['login_bg_position'] = $bgpos;
        $out['login_bg_overlay'] = self::clamp_int($input['login_bg_overlay'] ?? $d['login_bg_overlay'], 0, 80, (int)$d['login_bg_overlay']);

        foreach (['login_bg_color', 'login_bg_gradient_to', 'login_card_bg'] as $ck) {
            $val = isset($input[$ck]) ? (string)$input[$ck] : (string)$d[$ck];
            if (!self::is_hex_color($val)) {
                if ($collecterrors) {
                    $errors[] = $ck;
                }
                $val = (string)$d[$ck];
            }
            $out[$ck] = strtolower($val);
        }

        // Login-only copy — empty means fall back to dashboard brand_* at render time.
        $out['login_brand_mark'] = self::clamp_string_allow_empty($input['login_brand_mark'] ?? $d['login_brand_mark'], 40);
        $out['login_brand_sub'] = self::clamp_string_allow_empty($input['login_brand_sub'] ?? $d['login_brand_sub'], 80);
        $out['login_brand_eyebrow'] = self::clamp_string_allow_empty($input['login_brand_eyebrow'] ?? $d['login_brand_eyebrow'], 80);
        $out['login_heading'] = self::clamp_string_allow_empty($input['login_heading'] ?? $d['login_heading'], 60);

        $align = (string)($input['login_card_align'] ?? $d['login_card_align']);
        if (!in_array($align, ['center', 'left', 'right'], true)) {
            $align = (string)$d['login_card_align'];
            if ($collecterrors) {
                $errors[] = 'login_card_align';
            }
        }
        $out['login_card_align'] = $align;
        $out['login_card_width'] = self::clamp_int($input['login_card_width'] ?? $d['login_card_width'], 300, 520, (int)$d['login_card_width']);
        $out['login_card_radius'] = self::clamp_int($input['login_card_radius'] ?? $d['login_card_radius'], 0, 24, (int)$d['login_card_radius']);
        $lshadow = (string)($input['login_card_shadow'] ?? $d['login_card_shadow']);
        if (!in_array($lshadow, ['none', 'soft', 'medium'], true)) {
            $lshadow = (string)$d['login_card_shadow'];
            if ($collecterrors) {
                $errors[] = 'login_card_shadow';
            }
        }
        $out['login_card_shadow'] = $lshadow;
        $out['login_motion_enabled'] = !empty($input['login_motion_enabled']) ? 1 : 0;
        $out['login_has_logo_file'] = !empty($input['login_has_logo_file']) ? 1 : 0;
        $out['login_has_logo_tm_file'] = !empty($input['login_has_logo_tm_file']) ? 1 : 0;
        $out['login_has_bg_file'] = !empty($input['login_has_bg_file']) ? 1 : 0;
        $out['favicon_has_file'] = !empty($input['favicon_has_file']) ? 1 : 0;

        if ($collecterrors) {
            $out['_errors'] = $errors;
        }
        return $out;
    }

    /**
     * @param mixed $v
     * @param int $maxlen
     * @return string
     */
    private static function clamp_string_allow_empty($v, int $maxlen): string {
        $s = trim((string)$v);
        if ($s === '') {
            return '';
        }
        if (\core_text::strlen($s) > $maxlen) {
            $s = \core_text::substr($s, 0, $maxlen);
        }
        return $s;
    }

    /**
     * @param mixed $v
     * @param int $maxbytes
     * @param bool $clear
     * @param bool $collecterrors
     * @param string[] $errors
     * @param string $errkey
     * @return string
     */
    private static function clamp_image_dataurl($v, int $maxbytes, bool $clear, bool $collecterrors, array &$errors, string $errkey): string {
        if ($clear) {
            return '';
        }
        $s = trim((string)$v);
        if ($s === '') {
            return '';
        }
        if (strpos($s, 'data:image/') !== 0 || strlen($s) > $maxbytes) {
            if ($collecterrors) {
                $errors[] = $errkey;
            }
            return '';
        }
        return $s;
    }

    /**
     * Store uploaded login logo / background via Moodle file API.
     *
     * @param array $input
     * @param array $settings
     * @return array{settings:array,errors:string[]}
     */
    public static function process_login_uploads(array $input, array $settings): array {
        $errors = [];
        $context = \context_system::instance();

        if (!empty($input['login_logo_clear'])) {
            self::delete_login_area(self::FILEAREA_LOGIN_LOGO);
            $settings['login_has_logo_file'] = 0;
            $settings['login_logo_dataurl'] = '';
        } else if (!empty($_FILES['login_logo_file']['tmp_name']) && is_uploaded_file($_FILES['login_logo_file']['tmp_name'])) {
            $stored = self::store_login_image(
                self::FILEAREA_LOGIN_LOGO,
                $_FILES['login_logo_file'],
                self::LOGIN_LOGO_MAX_BYTES,
                ['image/png', 'image/jpeg', 'image/gif', 'image/webp']
            );
            if ($stored['ok']) {
                $settings['login_has_logo_file'] = 1;
                $settings['login_logo_dataurl'] = '';
            } else {
                $errors[] = 'login_logo_file';
            }
        } else if (trim((string)($settings['login_logo_dataurl'] ?? '')) !== '') {
            // Optional data-URL path (preview Apply without multipart).
            $stored = self::store_login_image_from_dataurl(
                self::FILEAREA_LOGIN_LOGO,
                (string)$settings['login_logo_dataurl'],
                self::LOGIN_LOGO_MAX_BYTES
            );
            if ($stored['ok']) {
                $settings['login_has_logo_file'] = 1;
                $settings['login_logo_dataurl'] = '';
            }
        }

        if (!empty($input['login_logo_tm_clear'])) {
            self::delete_login_area(self::FILEAREA_LOGIN_LOGO_TM);
            $settings['login_has_logo_tm_file'] = 0;
            $settings['login_logo_tm_dataurl'] = '';
        } else if (!empty($_FILES['login_logo_tm_file']['tmp_name']) && is_uploaded_file($_FILES['login_logo_tm_file']['tmp_name'])) {
            $stored = self::store_login_image(
                self::FILEAREA_LOGIN_LOGO_TM,
                $_FILES['login_logo_tm_file'],
                self::LOGIN_LOGO_MAX_BYTES,
                ['image/png', 'image/jpeg', 'image/gif', 'image/webp']
            );
            if ($stored['ok']) {
                $settings['login_has_logo_tm_file'] = 1;
                $settings['login_logo_tm_dataurl'] = '';
            } else {
                $errors[] = 'login_logo_tm_file';
            }
        } else if (trim((string)($settings['login_logo_tm_dataurl'] ?? '')) !== '') {
            $stored = self::store_login_image_from_dataurl(
                self::FILEAREA_LOGIN_LOGO_TM,
                (string)$settings['login_logo_tm_dataurl'],
                self::LOGIN_LOGO_MAX_BYTES
            );
            if ($stored['ok']) {
                $settings['login_has_logo_tm_file'] = 1;
                $settings['login_logo_tm_dataurl'] = '';
            }
        }

        if (!empty($input['login_bg_clear'])) {
            self::delete_login_area(self::FILEAREA_LOGIN_BG);
            $settings['login_has_bg_file'] = 0;
            $settings['login_bg_dataurl'] = '';
        } else if (!empty($_FILES['login_bg_file']['tmp_name']) && is_uploaded_file($_FILES['login_bg_file']['tmp_name'])) {
            $stored = self::store_login_image(
                self::FILEAREA_LOGIN_BG,
                $_FILES['login_bg_file'],
                self::LOGIN_BG_MAX_BYTES,
                ['image/png', 'image/jpeg', 'image/gif', 'image/webp']
            );
            if ($stored['ok']) {
                $settings['login_has_bg_file'] = 1;
                $settings['login_bg_dataurl'] = '';
            } else {
                $errors[] = 'login_bg_file';
            }
        } else if (trim((string)($settings['login_bg_dataurl'] ?? '')) !== '') {
            $stored = self::store_login_image_from_dataurl(
                self::FILEAREA_LOGIN_BG,
                (string)$settings['login_bg_dataurl'],
                self::LOGIN_BG_MAX_BYTES
            );
            if ($stored['ok']) {
                $settings['login_has_bg_file'] = 1;
                $settings['login_bg_dataurl'] = '';
            }
        }

        // Refresh flags from storage truth.
        $settings['login_has_logo_file'] = self::login_area_has_file(self::FILEAREA_LOGIN_LOGO) ? 1 : 0;
        $settings['login_has_logo_tm_file'] = self::login_area_has_file(self::FILEAREA_LOGIN_LOGO_TM) ? 1 : 0;
        $settings['login_has_bg_file'] = self::login_area_has_file(self::FILEAREA_LOGIN_BG) ? 1 : 0;

        return ['settings' => $settings, 'errors' => $errors];
    }

    /**
     * Store or clear the site favicon. PNG or ICO only.
     *
     * @param array $input
     * @param array $settings
     * @return array{settings:array,errors:string[]}
     */
    public static function process_favicon_upload(array $input, array $settings): array {
        $errors = [];
        if (!empty($input['favicon_clear'])) {
            self::delete_login_area(self::FILEAREA_FAVICON);
            $settings['favicon_has_file'] = 0;
        } else if (!empty($_FILES['favicon_file']['tmp_name']) && is_uploaded_file($_FILES['favicon_file']['tmp_name'])) {
            $stored = self::store_favicon_file($_FILES['favicon_file']);
            if ($stored['ok']) {
                $settings['favicon_has_file'] = 1;
            } else {
                $errors[] = 'favicon_file';
            }
        }
        $settings['favicon_has_file'] = self::login_area_has_file(self::FILEAREA_FAVICON) ? 1 : 0;
        return ['settings' => $settings, 'errors' => $errors];
    }

    /**
     * Keep the stored favicon on a content-addressed path so a replacement changes the URL path.
     *
     * @return \stored_file|null
     */
    public static function ensure_favicon_versioned_path() {
        $file = self::get_login_stored_file(self::FILEAREA_FAVICON);
        if (!$file) {
            return null;
        }
        $hash = (string)$file->get_contenthash();
        $filename = (string)$file->get_filename();
        $wanted = '/' . $hash . '/';
        if ($hash === '' || $file->get_filepath() === $wanted) {
            return $file;
        }
        $fs = get_file_storage();
        $existing = $fs->get_file(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $wanted,
            $filename
        );
        if (!$existing) {
            try {
                $fs->create_file_from_storedfile([
                    'contextid' => $file->get_contextid(),
                    'component' => $file->get_component(),
                    'filearea' => $file->get_filearea(),
                    'itemid' => $file->get_itemid(),
                    'filepath' => $wanted,
                    'filename' => $filename,
                ], $file);
            } catch (\Throwable $e) {
                $existing = $fs->get_file(
                    $file->get_contextid(),
                    $file->get_component(),
                    $file->get_filearea(),
                    $file->get_itemid(),
                    $wanted,
                    $filename
                );
                if (!$existing) {
                    return $file;
                }
            }
        }
        if ($file->get_filepath() !== $wanted || $file->get_filename() !== $filename) {
            $file->delete();
        }
        $moved = $fs->get_file(
            $file->get_contextid(),
            'local_tm_certification',
            self::FILEAREA_FAVICON,
            self::LOGIN_FILE_ITEMID,
            $wanted,
            $filename
        );
        return $moved ? $moved : self::get_login_stored_file(self::FILEAREA_FAVICON);
    }

    /**
     * Public favicon URL. The file content id is part of the path. Empty when unset.
     *
     * @return string
     */
    public static function favicon_url(): string {
        $file = self::ensure_favicon_versioned_path();
        if (!$file) {
            return '';
        }
        return \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        )->out(false);
    }

    /**
     * HTML link tags for the configured favicon.
     *
     * @return string
     */
    public static function favicon_link_tags(): string {
        $url = self::favicon_url();
        if ($url === '') {
            return '';
        }
        $file = self::get_login_stored_file(self::FILEAREA_FAVICON);
        $mime = 'image/png';
        if ($file && substr((string)$file->get_filename(), -4) === '.ico') {
            $mime = 'image/x-icon';
        }
        $js = dirname(__DIR__) . '/javascript/aicc_favicon.js';
        $plugin = new \stdClass();
        include dirname(__DIR__) . '/version.php';
        $jsurl = new \moodle_url('/local/tm_certification/javascript/aicc_favicon.js', [
            'v' => !empty($plugin->version) ? (int)$plugin->version : 0,
            'm' => is_readable($js) ? (int)filemtime($js) : 0,
        ]);
        return \html_writer::empty_tag('link', [
            'rel' => 'icon',
            'type' => $mime,
            'href' => $url,
            'id' => 'aicc-favicon',
        ]) . \html_writer::empty_tag('link', [
            'rel' => 'shortcut icon',
            'href' => $url,
            'id' => 'aicc-favicon-shortcut',
        ]) . \html_writer::tag('script', '', [
            'src' => $jsurl->out(false),
        ]);
    }

    /**
     * @param array $file
     * @return array{ok:bool}
     */
    private static function store_favicon_file(array $file): array {
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > self::FAVICON_MAX_BYTES) {
            return ['ok' => false];
        }
        $tmp = (string)$file['tmp_name'];
        $raw = @file_get_contents($tmp);
        if ($raw === false || $raw === '') {
            return ['ok' => false];
        }
        $ext = '';
        if (strncmp($raw, "\x89PNG\r\n\x1a\n", 8) === 0) {
            $ext = 'png';
        } else if (strncmp($raw, "\x00\x00\x01\x00", 4) === 0) {
            $ext = 'ico';
        }
        if ($ext === '') {
            return ['ok' => false];
        }
        self::delete_login_area(self::FILEAREA_FAVICON);
        $fs = get_file_storage();
        $context = \context_system::instance();
        $record = [
            'contextid' => $context->id,
            'component' => 'local_tm_certification',
            'filearea' => self::FILEAREA_FAVICON,
            'itemid' => self::LOGIN_FILE_ITEMID,
            'filepath' => '/',
            'filename' => 'favicon.' . $ext,
        ];
        $fs->create_file_from_pathname($record, $tmp);
        self::ensure_favicon_versioned_path();
        return ['ok' => true];
    }

    /**
     * @param string $filearea
     * @return void
     */
    public static function delete_login_area(string $filearea): void {
        $fs = get_file_storage();
        $context = \context_system::instance();
        $fs->delete_area_files($context->id, 'local_tm_certification', $filearea, self::LOGIN_FILE_ITEMID);
    }

    /**
     * @param string $filearea
     * @return bool
     */
    public static function login_area_has_file(string $filearea): bool {
        return self::get_login_stored_file($filearea) !== null;
    }

    /**
     * @param string $filearea
     * @return \stored_file|null
     */
    public static function get_login_stored_file(string $filearea) {
        $fs = get_file_storage();
        $context = \context_system::instance();
        $files = $fs->get_area_files(
            $context->id,
            'local_tm_certification',
            $filearea,
            self::LOGIN_FILE_ITEMID,
            'itemid, filepath, filename',
            false
        );
        $fallback = null;
        foreach ($files as $file) {
            if ($file->is_directory()) {
                continue;
            }
            if ($filearea === self::FILEAREA_FAVICON && $file->get_filepath() !== '/') {
                return $file;
            }
            if ($fallback === null) {
                $fallback = $file;
            }
        }
        return $fallback;
    }

    /**
     * @param array $file
     * @param string $filearea
     * @param int $maxbytes
     * @param string[] $mimes
     * @return array{ok:bool}
     */
    private static function store_login_image(string $filearea, array $file, int $maxbytes, array $mimes): array {
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxbytes) {
            return ['ok' => false];
        }
        $tmp = (string)$file['tmp_name'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $tmp) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if (!in_array($mime, $mimes, true)) {
            return ['ok' => false];
        }
        $extmap = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        $ext = $extmap[$mime] ?? 'bin';
        $filename = $filearea . '.' . $ext;

        self::delete_login_area($filearea);
        $fs = get_file_storage();
        $context = \context_system::instance();
        $record = [
            'contextid' => $context->id,
            'component' => 'local_tm_certification',
            'filearea' => $filearea,
            'itemid' => self::LOGIN_FILE_ITEMID,
            'filepath' => '/',
            'filename' => $filename,
        ];
        $fs->create_file_from_pathname($record, $tmp);
        return ['ok' => true];
    }

    /**
     * @param string $filearea
     * @param string $dataurl
     * @param int $maxbytes
     * @return array{ok:bool}
     */
    private static function store_login_image_from_dataurl(string $filearea, string $dataurl, int $maxbytes): array {
        if (!preg_match('#^data:(image/(png|jpeg|jpg|gif|webp));base64,#i', $dataurl, $m)) {
            return ['ok' => false];
        }
        $mime = strtolower($m[1]);
        if ($mime === 'image/jpg') {
            $mime = 'image/jpeg';
        }
        $raw = base64_decode(substr($dataurl, strpos($dataurl, ',') + 1), true);
        if ($raw === false || strlen($raw) > $maxbytes) {
            return ['ok' => false];
        }
        $extmap = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        $ext = $extmap[$mime] ?? 'bin';
        $filename = $filearea . '.' . $ext;
        self::delete_login_area($filearea);
        $fs = get_file_storage();
        $context = \context_system::instance();
        $record = [
            'contextid' => $context->id,
            'component' => 'local_tm_certification',
            'filearea' => $filearea,
            'itemid' => self::LOGIN_FILE_ITEMID,
            'filepath' => '/',
            'filename' => $filename,
        ];
        $fs->create_file_from_string($record, $raw);
        return ['ok' => true];
    }

    /**
     * Public pluginfile URL or data-URL fallback for the TC login logo.
     *
     * @param array|null $settings
     * @return string
     */
    public static function login_logo_url(?array $settings = null): string {
        $s = $settings ?? self::get_settings();
        $data = trim((string)($s['login_logo_dataurl'] ?? ''));
        // Do not fall back to the TM logo or dashboard logo_dataurl.
        return self::login_area_public_url(self::FILEAREA_LOGIN_LOGO, $data);
    }

    /**
     * Public pluginfile URL or data-URL fallback for the TM login logo.
     *
     * @param array|null $settings
     * @return string
     */
    public static function login_logo_tm_url(?array $settings = null): string {
        $s = $settings ?? self::get_settings();
        $data = trim((string)($s['login_logo_tm_dataurl'] ?? ''));
        return self::login_area_public_url(self::FILEAREA_LOGIN_LOGO_TM, $data);
    }

    /**
     * @param string $filearea
     * @param string $dataurl
     * @return string
     */
    private static function login_area_public_url(string $filearea, string $dataurl): string {
        $file = self::get_login_stored_file($filearea);
        if ($file) {
            return \moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                $file->get_component(),
                $file->get_filearea(),
                $file->get_itemid(),
                $file->get_filepath(),
                $file->get_filename()
            )->out(false) . '?t=' . $file->get_timemodified();
        }
        return $dataurl;
    }

    /**
     * @param array|null $settings
     * @return string
     */
    public static function login_bg_url(?array $settings = null): string {
        $s = $settings ?? self::get_settings();
        $file = self::get_login_stored_file(self::FILEAREA_LOGIN_BG);
        if ($file) {
            return \moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                $file->get_component(),
                $file->get_filearea(),
                $file->get_itemid(),
                $file->get_filepath(),
                $file->get_filename()
            )->out(false) . '?t=' . $file->get_timemodified();
        }
        return trim((string)($s['login_bg_dataurl'] ?? ''));
    }

    /**
     * Login brand copy — uses login_* overrides when set, else dashboard brand_*.
     *
     * @param array|null $settings
     * @return array{mark:string,sub:string,eyebrow:string}
     */
    public static function login_brand_copy(?array $settings = null): array {
        $s = $settings ?? self::get_settings();
        $mark = trim((string)($s['login_brand_mark'] ?? ''));
        $sub = trim((string)($s['login_brand_sub'] ?? ''));
        $eye = trim((string)($s['login_brand_eyebrow'] ?? ''));
        return [
            'mark' => $mark !== '' ? $mark : (string)$s['brand_mark'],
            'sub' => $sub !== '' ? $sub : self::factory_brand_text((string)$s['brand_sub'], 'brand_sub', 'aicc_shell_brand_sub'),
            'eyebrow' => $eye !== '' ? $eye : self::factory_brand_text((string)$s['brand_eyebrow'], 'brand_eyebrow', 'aicc_shell_eyebrow'),
        ];
    }

    /**
     * CSS custom properties for the login root (does not touch dashboard shell vars).
     *
     * @param array|null $settings
     * @return string
     */
    public static function login_inline_style_vars(?array $settings = null): string {
        $s = $settings ?? self::get_settings();
        $shadow = '0 12px 32px rgba(8, 24, 32, 0.2)';
        if ($s['login_card_shadow'] === 'none') {
            $shadow = 'none';
        } else if ($s['login_card_shadow'] === 'soft') {
            $shadow = '0 6px 18px rgba(8, 24, 32, 0.12)';
        }
        $overlay = max(0, min(80, (int)$s['login_bg_overlay'])) / 100;
        $from = (string)$s['login_bg_color'];
        $to = (string)$s['login_bg_gradient_to'];
        $parts = [
            // F01: TC and TM share one display height; keep aspect ratio via CSS.
            '--aicc-login-logo-h:' . (int)$s['login_logo_height'] . 'px',
            '--aicc-login-bg-size:' . $s['login_bg_size'],
            '--aicc-login-bg-pos:' . $s['login_bg_position'],
            '--aicc-login-overlay:' . $overlay,
            '--aicc-login-bg-color:' . $from,
            '--aicc-login-bg-gradient:linear-gradient(145deg,' . $from . ' 0%,' . $to . ' 100%)',
            '--aicc-login-card-w:' . (int)$s['login_card_width'] . 'px',
            '--aicc-login-card-radius:' . (int)$s['login_card_radius'] . 'px',
            '--aicc-login-card-shadow:' . $shadow,
            '--aicc-login-card-bg:' . $s['login_card_bg'],
            '--aicc-blue:' . $s['color_primary'],
            '--aicc-blue-mid:' . $s['color_primary_mid'],
            '--aicc-green:' . $s['color_accent'],
            '--aicc-ink:' . $s['color_ink'],
            '--aicc-muted:' . $s['color_muted'],
            '--aicc-radius:' . (int)$s['radius'] . 'px',
            '--aicc-font:"' . addcslashes((string)$s['font_zh'], '"') . '","' . addcslashes((string)$s['font_en'], '"') . '",sans-serif',
            '--aicc-font-size:' . (int)$s['font_size_base'] . 'px',
            '--aicc-fw-body:' . (int)$s['font_weight_body'],
            '--aicc-fw-bold:' . (int)$s['font_weight_bold'],
            '--aicc-motion:' . (!empty($s['login_motion_enabled']) ? ((int)$s['motion_ms'] . 'ms') : '0ms'),
        ];
        return implode(';', $parts);
    }

    /**
     * Allow empty or http(s) URL only.
     *
     * @param mixed $v
     * @param bool $collecterrors
     * @param string[] $errors
     * @return string
     */
    private static function clamp_http_url($v, bool $collecterrors, array &$errors): string {
        $s = trim((string)$v);
        if ($s === '') {
            return '';
        }
        if (!preg_match('#^https?://#i', $s) || \core_text::strlen($s) > 255) {
            if ($collecterrors) {
                $errors[] = 'url';
            }
            return '';
        }
        return $s;
    }

    /**
     * Inline CSS variables for AICC scope only (never global :root alone).
     */
    public static function css_variables_block(?array $settings = null): string {
        $s = $settings ?? self::get_settings();
        $shadow = '0 12px 32px rgba(8, 24, 32, 0.2)';
        if ($s['shadow'] === 'none') {
            $shadow = 'none';
        } else if ($s['shadow'] === 'soft') {
            $shadow = '0 6px 18px rgba(8, 24, 32, 0.12)';
        }
        $pad = ($s['density'] === 'compact') ? '12px' : '16px';
        $motion = !empty($s['motion_enabled']) ? ((int)$s['motion_ms']) . 'ms' : '0ms';
        $maxw = ((int)$s['content_max_width'] > 0) ? ((int)$s['content_max_width'] . 'px') : 'none';

        $lines = [
            '--aicc-blue:' . $s['color_primary'],
            '--aicc-blue-mid:' . $s['color_primary_mid'],
            '--aicc-blue-deep:' . self::shade_hex($s['color_primary'], -0.25),
            '--aicc-green:' . $s['color_accent'],
            '--aicc-frame:' . $s['color_frame'],
            '--aicc-work:' . $s['color_work'],
            '--aicc-ink:' . $s['color_ink'],
            '--aicc-muted:' . $s['color_muted'],
            '--aicc-nav-w:' . (int)$s['sidebar_width'] . 'px',
            '--aicc-radius:' . (int)$s['radius'] . 'px',
            '--aicc-shadow:' . $shadow,
            '--aicc-pad:' . $pad,
            '--aicc-motion:' . $motion,
            '--aicc-content-max:' . $maxw,
            '--aicc-font-size:' . (int)$s['font_size_base'] . 'px',
            '--aicc-fw-body:' . (int)$s['font_weight_body'],
            '--aicc-fw-bold:' . (int)$s['font_weight_bold'],
            '--aicc-font:"' . addcslashes((string)$s['font_zh'], '"') . '","' . addcslashes((string)$s['font_en'], '"') . '",sans-serif',
            '--aicc-font-en:"' . addcslashes((string)$s['font_en'], '"') . '","' . addcslashes((string)$s['font_zh'], '"') . '",sans-serif',
            '--aicc-font-num:"' . addcslashes((string)$s['font_num'], '"') . '",sans-serif',
            '--aicc-font-mono:"' . addcslashes((string)$s['font_mono'], '"') . '",ui-monospace,monospace',
            '--aicc-cert-thumb-w:' . (int)$s['dash_certs_thumb_width'] . 'px',
        ];
        $body = implode(';', $lines) . ';';
        // Login page consumes colour/font tokens only; layout nav width stays dashboard-scoped.
        return '.aicc-scope,.aicc-shell,.aicc-home-wrap,body.aicc-dash-page,body.aicc-login-page .aicc-login{' . $body . '}';
    }

    /**
     * Brand copy for shell (falls back to lang if empty).
     *
     * @return array{mark:string,sub:string,eyebrow:string}
     */
    public static function brand_copy(): array {
        $s = self::get_settings();
        return [
            'mark' => (string)$s['brand_mark'],
            'sub' => self::factory_brand_text((string)$s['brand_sub'], 'brand_sub', 'aicc_shell_brand_sub'),
            'eyebrow' => self::factory_brand_text((string)$s['brand_eyebrow'], 'brand_eyebrow', 'aicc_shell_eyebrow'),
        ];
    }

    /**
     * English (and other) lang packs can replace the factory brand text.
     * A value the owner saved that differs from the factory default is kept as written.
     *
     * @param string $stored
     * @param string $defaultfield
     * @param string $langkey
     * @return string
     */
    private static function factory_brand_text(string $stored, string $defaultfield, string $langkey): string {
        $factory = (string)(self::defaults()[$defaultfield] ?? '');
        if ($stored !== '' && $stored !== $factory) {
            return $stored;
        }
        $text = get_string($langkey, 'local_tm_certification');
        if (!is_string($text) || $text === '' || strpos($text, '[[') === 0) {
            return $stored !== '' ? $stored : $factory;
        }
        return $text;
    }

    public static function sidebar_collapsed_default(): bool {
        $s = self::get_settings();
        return !empty($s['sidebar_collapsed_default']);
    }

    private static function is_hex_color(string $v): bool {
        return (bool)preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $v);
    }

    private static function clamp_string($v, int $maxlen, string $fallback): string {
        $s = trim((string)$v);
        if ($s === '') {
            return $fallback;
        }
        if (\core_text::strlen($s) > $maxlen) {
            $s = \core_text::substr($s, 0, $maxlen);
        }
        return $s;
    }

    private static function clamp_int($v, int $min, int $max, int $fallback): int {
        if (!is_numeric($v)) {
            return $fallback;
        }
        $n = (int)$v;
        if ($n < $min || $n > $max) {
            return $fallback;
        }
        return $n;
    }

    private static function clamp_weight($v, int $fallback): int {
        $allowed = [300, 400, 500, 600, 700, 800];
        $n = (int)$v;
        return in_array($n, $allowed, true) ? $n : $fallback;
    }

    /**
     * @param mixed $v
     * @param int[] $allowed
     * @param int $fallback
     * @return int
     */
    private static function clamp_weight_to_list($v, array $allowed, int $fallback): int {
        if (empty($allowed)) {
            return self::clamp_weight($v, $fallback);
        }
        $n = (int)$v;
        if (in_array($n, $allowed, true)) {
            return $n;
        }
        // Snap to nearest deployed weight.
        $best = (int)$allowed[0];
        $bestdist = abs($n - $best);
        foreach ($allowed as $w) {
            $w = (int)$w;
            $dist = abs($n - $w);
            if ($dist < $bestdist) {
                $bestdist = $dist;
                $best = $w;
            }
        }
        return $best;
    }

    /**
     * @param mixed $v
     * @param string $role
     * @param string $fallback
     * @param bool $collecterrors
     * @param string[] $errors
     * @return string
     */
    private static function clamp_font_family($v, string $role, string $fallback, bool $collecterrors, array &$errors): string {
        $name = trim((string)$v);
        $allowed = array_keys(self::font_options_for_role($role));
        if ($name !== '' && in_array($name, $allowed, true)) {
            return $name;
        }
        if ($collecterrors && $name !== '' && $name !== $fallback) {
            $errors[] = 'font_' . $role;
        }
        return $fallback;
    }

    /**
     * Simple hex shade for derived deep color.
     */
    private static function shade_hex(string $hex, float $ratio): string {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) !== 6) {
            return '#003d52';
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $r = (int)max(0, min(255, $r + (int)round(255 * $ratio)));
        $g = (int)max(0, min(255, $g + (int)round(255 * $ratio)));
        $b = (int)max(0, min(255, $b + (int)round(255 * $ratio)));
        return sprintf('#%02x%02x%02x', $r, $g, $b);
    }
}
