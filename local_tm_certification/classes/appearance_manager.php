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
            'motion_ms' => 320,
            'brand_mark' => 'AICC',
            'brand_sub' => 'TM Academy 檢定',
            'brand_eyebrow' => 'AICC 檢定平台',
            'logo_dataurl' => '',
            'dash_certs_enabled' => 1,
            'dash_certs_thumb_width' => 220,
            // Phase 9 login appearance (custom login page still OFF until login_page_manager enable).
            'login_footer_text' => '',
            'login_privacy_url' => '',
            'login_contact_url' => '',
            'login_bg_dataurl' => '',
        ];
    }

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
        $sanitized = self::sanitize($input, true);
        $errors = $sanitized['_errors'] ?? [];
        unset($sanitized['_errors']);
        // Always persist sanitized values (invalid fields fall back); surface warnings to UI.
        $current = self::get_settings();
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

        $logo = isset($input['logo_dataurl']) ? trim((string)$input['logo_dataurl']) : '';
        if ($logo !== '' && strpos($logo, 'data:image/') !== 0) {
            if ($collecterrors) {
                $errors[] = 'logo_dataurl';
            }
            $logo = '';
        }
        if (strlen($logo) > 200000) {
            if ($collecterrors) {
                $errors[] = 'logo_dataurl';
            }
            $logo = '';
        }
        $out['logo_dataurl'] = $logo;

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

        $loginbg = isset($input['login_bg_dataurl']) ? trim((string)$input['login_bg_dataurl']) : '';
        if ($loginbg !== '' && strpos($loginbg, 'data:image/') !== 0) {
            if ($collecterrors) {
                $errors[] = 'login_bg_dataurl';
            }
            $loginbg = '';
        }
        if (strlen($loginbg) > 400000) {
            if ($collecterrors) {
                $errors[] = 'login_bg_dataurl';
            }
            $loginbg = '';
        }
        // Preserve previous bg when form omits (empty) unless explicitly cleared later.
        if ($loginbg === '' && !$collecterrors && !empty($d['login_bg_dataurl'])) {
            $loginbg = (string)$d['login_bg_dataurl'];
        }
        if ($collecterrors && array_key_exists('login_bg_dataurl', $input) && trim((string)$input['login_bg_dataurl']) === '') {
            $loginbg = '';
        }
        $out['login_bg_dataurl'] = $loginbg;

        if ($collecterrors) {
            $out['_errors'] = $errors;
        }
        return $out;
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
        if (!preg_match('#^https?://#i', $s) || core_text::strlen($s) > 255) {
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
        return '.aicc-scope,.aicc-shell,.aicc-home-wrap,body.aicc-dash-page{' . $body . '}';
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
            'sub' => (string)$s['brand_sub'],
            'eyebrow' => (string)$s['brand_eyebrow'],
        ];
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
