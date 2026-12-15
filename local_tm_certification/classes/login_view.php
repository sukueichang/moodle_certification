<?php
/**
 * Shared AICC login markup (live page + Appearance preview).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class login_view {

    /**
     * Build login shell HTML (no Moodle chrome).
     *
     * @param array $opts {
     *   settings?: array,
     *   preview?: bool,
     *   errormsg?: string,
     *   username?: string,
     *   customenabled?: bool,
     *   logintoken?: string,
     *   formaction?: string,
     *   showqueryentry?: bool,   // U22 public account lookup only
     *   showforgotentry?: bool,  // Moodle native forgot-password (independent of U22)
     *   forgoturl?: string,
     *   showssoentry?: bool,     // instructor bridge: 講師登入 (TM Online Training SSO)
     *   ssourl?: string,
     * }
     * @return string
     */
    public static function render(array $opts = []): string {
        require_once(__DIR__ . '/appearance_manager.php');
        global $CFG;

        $settings = $opts['settings'] ?? appearance_manager::get_settings();
        $preview = !empty($opts['preview']);
        $errormsg = (string)($opts['errormsg'] ?? '');
        $username = (string)($opts['username'] ?? '');
        $customenabled = array_key_exists('customenabled', $opts)
            ? !empty($opts['customenabled'])
            : login_page_manager::is_enabled();
        $logintoken = (string)($opts['logintoken'] ?? '');
        $formaction = (string)($opts['formaction'] ?? login_page_manager::login_url()->out(false));
        // U22: account lookup only (privacy ack + master switch).
        $showqueryentry = array_key_exists('showqueryentry', $opts)
            ? !empty($opts['showqueryentry'])
            : false;
        // Forgot password is independent of U22 — Moodle native recovery.
        $showforgotentry = array_key_exists('showforgotentry', $opts)
            ? !empty($opts['showforgotentry'])
            : true;
        if (!empty($opts['forgoturl'])) {
            $forgoturl = (string)$opts['forgoturl'];
        } else {
            $forgoturl = login_page_manager::forgot_url()->out(false);
        }

        $brand = appearance_manager::login_brand_copy($settings);
        $bgurl = appearance_manager::login_bg_url($settings);

        $styleparts = [];
        $styleparts[] = appearance_manager::login_inline_style_vars($settings);
        if ($bgurl !== '') {
            $styleparts[] = '--aicc-login-bg-image:url("' . $bgurl . '")';
        }
        $rootstyle = implode(';', $styleparts);

        $rootclass = 'aicc-login aicc-scope';
        if ($preview) {
            $rootclass .= ' aicc-login--preview';
        }
        if (!empty($settings['login_motion_enabled'])) {
            $rootclass .= ' aicc-login--motion';
        }
        $align = (string)($settings['login_card_align'] ?? 'center');
        $rootclass .= ' aicc-login--align-' . preg_replace('/[^a-z]/', '', $align);

        $html = \html_writer::start_div($rootclass, [
            'id' => $preview ? 'aicc-login-preview-root' : 'aicc-login',
            'style' => $rootstyle,
            'data-preview' => $preview ? '1' : '0',
        ]);

        // Language switch — fixed labels, not Moodle locale codes.
        $html .= \html_writer::start_div('aicc-login__lang');
        $currentlang = current_language();
        $langlabels = [
            'zh_tw' => '繁體中文',
            'en' => 'English',
        ];
        foreach ($langlabels as $code => $label) {
            if ($preview) {
                $cls = 'aicc-login__lang-link' . ($currentlang === $code ? ' is-active' : '');
                $html .= \html_writer::span($label, $cls, ['data-lang' => $code]);
            } else {
                $url = new \moodle_url(login_page_manager::login_url(), ['lang' => $code, 'langset' => 1]);
                $cls = 'aicc-login__lang-link' . ($currentlang === $code ? ' is-active' : '');
                $html .= \html_writer::link($url, $label, ['class' => $cls]);
            }
        }
        $html .= \html_writer::end_div();

        $html .= \html_writer::start_div('aicc-login__viewport');
        $html .= \html_writer::start_div('aicc-login__stage');

        $html .= \html_writer::start_div('aicc-login__brand');
        $html .= self::render_logo_row($settings);
        $html .= \html_writer::div(s($brand['mark']), 'aicc-login__mark');
        if ($brand['sub'] !== '') {
            $html .= \html_writer::div(s($brand['sub']), 'aicc-login__sub');
        }
        if ($brand['eyebrow'] !== '') {
            $html .= \html_writer::div(s($brand['eyebrow']), 'aicc-login__eyebrow');
        }
        $html .= \html_writer::end_div();

        $html .= \html_writer::start_div('aicc-login__card');
        $heading = trim((string)($settings['login_heading'] ?? ''));
        if ($heading === '') {
            $heading = get_string('aicc_login_heading', 'local_tm_certification');
        }
        $html .= \html_writer::tag('h1', s($heading), ['class' => 'aicc-login__title']);

        if (!$customenabled && !$preview) {
            $html .= \html_writer::div(
                get_string('aicc_login_preview_only', 'local_tm_certification'),
                'aicc-alert aicc-alert--info'
            );
        }
        if ($preview) {
            $html .= \html_writer::div(
                get_string('aicc_login_preview_sandbox', 'local_tm_certification'),
                'aicc-alert aicc-alert--info'
            );
        }
        if ($errormsg !== '') {
            $html .= \html_writer::div(s($errormsg), 'aicc-alert aicc-alert--error');
        }

        $formattrs = [
            'method' => 'post',
            'action' => $preview ? '#' : $formaction,
            'class' => 'aicc-login__form',
            'id' => $preview ? 'aicc-login-form-preview' : 'aicc-login-form',
            'autocomplete' => $preview ? 'off' : 'on',
        ];
        if ($preview) {
            $formattrs['onsubmit'] = 'return false;';
        }
        $html .= \html_writer::start_tag('form', $formattrs);
        if (!$preview) {
            $html .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            $html .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'logintoken', 'value' => $logintoken]);
        }

        $userattrs = [
            'type' => 'text',
            'id' => $preview ? 'aicc-username-pv' : 'aicc-username',
            'class' => 'aicc-login__input',
            'value' => s($username),
            'autocapitalize' => 'none',
            'autocorrect' => 'off',
            'autocomplete' => $preview ? 'off' : 'username',
            'required' => 'required',
        ];
        $pwattrs = [
            'type' => 'password',
            'id' => $preview ? 'aicc-password-pv' : 'aicc-password',
            'class' => 'aicc-login__input aicc-login__input--password',
            'autocomplete' => $preview ? 'off' : 'current-password',
            'required' => 'required',
        ];
        if (!$preview) {
            $userattrs['name'] = 'username';
            $pwattrs['name'] = 'password';
        } else {
            $userattrs['readonly'] = 'readonly';
            $pwattrs['readonly'] = 'readonly';
        }

        $html .= \html_writer::start_div('aicc-login__field');
        $html .= \html_writer::tag('label', get_string('username'), [
            'for' => $userattrs['id'],
        ]);
        $html .= \html_writer::empty_tag('input', $userattrs);
        $html .= \html_writer::end_div();

        $html .= \html_writer::start_div('aicc-login__field');
        $html .= \html_writer::tag('label', get_string('password'), [
            'for' => $pwattrs['id'],
        ]);
        $html .= \html_writer::start_div('aicc-login__password-wrap');
        $html .= \html_writer::empty_tag('input', $pwattrs);
        $html .= \html_writer::tag('button', get_string('aicc_login_show_password', 'local_tm_certification'), [
            'type' => 'button',
            'class' => 'aicc-login__toggle-pw',
            'data-aicc-toggle-pw' => $pwattrs['id'],
            'aria-pressed' => 'false',
        ]);
        $html .= \html_writer::end_div();
        $html .= \html_writer::end_div();

        $submitattrs = [
            'type' => $preview ? 'button' : 'submit',
            'class' => 'aicc-btn aicc-btn--primary aicc-login__submit',
        ];
        if ($preview) {
            $submitattrs['disabled'] = 'disabled';
        }
        $html .= \html_writer::tag('button', get_string('login'), $submitattrs);
        $html .= \html_writer::end_tag('form');

        if (!empty($opts['showssoentry']) && !empty($opts['ssourl'])) {
            $html .= \html_writer::div(
                \html_writer::link((string)$opts['ssourl'], get_string('bridge_login_instructor', 'local_tm_certification'), [
                    'class' => 'aicc-btn aicc-btn--ghost aicc-login__sso-btn',
                    'id' => 'aicc-login-instructor',
                    'rel' => 'nofollow',
                ]),
                'aicc-login__sso'
            );
            $html .= \html_writer::div(get_string('bridge_login_instructor_hint', 'local_tm_certification'),
                'aicc-login__sso-hint');
        }

        if ($showqueryentry || $showforgotentry) {
            $html .= \html_writer::start_div('aicc-login__links');
            if ($showqueryentry) {
                $queryattrs = [
                    'type' => 'button',
                    'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
                    'id' => $preview ? 'aicc-login-open-query-pv' : 'aicc-login-open-query',
                ];
                if ($preview) {
                    $queryattrs['disabled'] = 'disabled';
                }
                $html .= \html_writer::tag(
                    'button',
                    get_string('aicc_login_open_query', 'local_tm_certification'),
                    $queryattrs
                );
            }
            if ($showforgotentry) {
                if ($preview) {
                    $html .= \html_writer::tag('button', get_string('aicc_login_forgot_entry', 'local_tm_certification'), [
                        'type' => 'button',
                        'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
                        'id' => 'aicc-login-forgot-pv',
                        'disabled' => 'disabled',
                    ]);
                } else {
                    // Native Moodle recovery — not the U22 account-query modal.
                    $html .= \html_writer::link($forgoturl, get_string('aicc_login_forgot_entry', 'local_tm_certification'), [
                        'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
                        'id' => 'aicc-login-forgot',
                    ]);
                }
            }
            $html .= \html_writer::end_div();
        }
        $html .= \html_writer::end_div(); // card
        $html .= \html_writer::end_div(); // stage

        $footer = trim((string)($settings['login_footer_text'] ?? ''));
        $privacyurl = trim((string)($settings['login_privacy_url'] ?? ''));
        $contacturl = trim((string)($settings['login_contact_url'] ?? ''));
        $html .= \html_writer::start_tag('footer', ['class' => 'aicc-login__footer']);
        if ($footer !== '') {
            $html .= \html_writer::div(s($footer), 'aicc-login__footer-text');
        } else {
            $html .= \html_writer::div(
                s($brand['mark'] . ' · ' . get_string('aicc_login_copyright', 'local_tm_certification', date('Y'))),
                'aicc-login__footer-text'
            );
        }
        $html .= \html_writer::start_div('aicc-login__footer-links');
        if ($privacyurl !== '') {
            $html .= \html_writer::link($privacyurl, get_string('aicc_login_privacy_link', 'local_tm_certification'), [
                'target' => '_blank',
                'rel' => 'noopener noreferrer',
            ]);
        } else if ($preview) {
            $html .= \html_writer::span(get_string('aicc_login_privacy_link', 'local_tm_certification'), 'aicc-login__footer-ghost');
        }
        if ($contacturl !== '') {
            $html .= \html_writer::link($contacturl, get_string('aicc_login_contact_link', 'local_tm_certification'), [
                'target' => '_blank',
                'rel' => 'noopener noreferrer',
            ]);
        } else if ($preview) {
            $html .= \html_writer::span(get_string('aicc_login_contact_link', 'local_tm_certification'), 'aicc-login__footer-ghost');
        }
        $html .= \html_writer::end_div();
        $html .= \html_writer::end_tag('footer');
        $html .= \html_writer::end_div(); // viewport

        if (!$preview) {
            $html .= \html_writer::div('', 'aicc-login-modal', [
                'id' => 'aicc-login-modal',
                'hidden' => 'hidden',
                'role' => 'dialog',
                'aria-modal' => 'true',
                'aria-labelledby' => 'aicc-login-modal-title',
            ]);
        }

        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * TC Logo and TM Logo in one row. The separator is shown only when both are set.
     *
     * @param array $settings
     * @return string
     */
    private static function render_logo_row(array $settings): string {
        $tc = appearance_manager::login_logo_url($settings);
        $tm = appearance_manager::login_logo_tm_url($settings);
        if ($tc === '' && $tm === '') {
            return '';
        }
        $html = \html_writer::start_div('aicc-login__logos');
        if ($tc !== '') {
            $html .= \html_writer::empty_tag('img', [
                'src' => $tc,
                'alt' => get_string('aicc_login_logo_file', 'local_tm_certification'),
                'class' => 'aicc-login__logo aicc-login__logo--tc',
            ]);
        }
        // R15: no vertical separator between TC and TM; flex gap provides spacing.
        if ($tm !== '') {
            $html .= \html_writer::empty_tag('img', [
                'src' => $tm,
                'alt' => get_string('aicc_login_logo_tm_file', 'local_tm_certification'),
                'class' => 'aicc-login__logo aicc-login__logo--tm',
            ]);
        }
        $html .= \html_writer::end_div();
        return $html;
    }

    /**
     * AICC forgot-password request form. Token set-password stays native.
     *
     * @param array $opts
     * @return string
     */
    public static function render_forgot(array $opts = []): string {
        require_once(__DIR__ . '/appearance_manager.php');
        $settings = $opts['settings'] ?? appearance_manager::get_settings();
        $notice = (string)($opts['notice'] ?? '');
        $errormsg = (string)($opts['errormsg'] ?? '');
        $sent = !empty($opts['sent']);
        $loginurl = login_page_manager::login_url();

        $brand = appearance_manager::login_brand_copy($settings);
        $bgurl = appearance_manager::login_bg_url($settings);
        $styleparts = [appearance_manager::login_inline_style_vars($settings)];
        if ($bgurl !== '') {
            $styleparts[] = '--aicc-login-bg-image:url("' . $bgurl . '")';
        }

        $html = \html_writer::start_div('aicc-login aicc-scope', [
            'id' => 'aicc-login',
            'style' => implode(';', $styleparts),
        ]);
        $html .= \html_writer::start_div('aicc-login__lang');
        $currentlang = current_language();
        foreach (['zh_tw' => '繁體中文', 'en' => 'English'] as $code => $label) {
            $url = new \moodle_url(login_page_manager::forgot_url(), ['lang' => $code, 'langset' => 1]);
            $cls = 'aicc-login__lang-link' . ($currentlang === $code ? ' is-active' : '');
            $html .= \html_writer::link($url, $label, ['class' => $cls]);
        }
        $html .= \html_writer::end_div();
        $html .= \html_writer::start_div('aicc-login__viewport');
        $html .= \html_writer::start_div('aicc-login__stage');
        $html .= \html_writer::start_div('aicc-login__brand');
        $html .= self::render_logo_row($settings);
        $html .= \html_writer::div(s($brand['mark']), 'aicc-login__mark');
        $html .= \html_writer::end_div();
        $html .= \html_writer::start_div('aicc-login__card');
        $html .= \html_writer::tag('h1', get_string('aicc_forgot_title', 'local_tm_certification'), [
            'class' => 'aicc-login__title',
        ]);
        $html .= \html_writer::div(get_string('aicc_forgot_intro', 'local_tm_certification'), 'aicc-login__lead');
        if ($errormsg !== '') {
            $html .= \html_writer::div(s($errormsg), 'aicc-alert aicc-alert--error');
        }
        if ($sent) {
            $html .= \html_writer::div(
                $notice !== '' ? s($notice) : get_string('aicc_forgot_sent', 'local_tm_certification'),
                'aicc-alert aicc-alert--ok'
            );
        } else {
            $html .= \html_writer::start_tag('form', [
                'method' => 'post',
                'action' => login_page_manager::forgot_url()->out(false),
                'class' => 'aicc-login__form',
            ]);
            $html .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
            $html .= \html_writer::start_div('aicc-login__field');
            $html .= \html_writer::tag('label', get_string('username'), ['for' => 'aicc-forgot-username']);
            $html .= \html_writer::empty_tag('input', [
                'type' => 'text',
                'id' => 'aicc-forgot-username',
                'name' => 'username',
                'class' => 'aicc-login__input',
                'autocapitalize' => 'none',
                'autocomplete' => 'username',
            ]);
            $html .= \html_writer::end_div();
            $html .= \html_writer::div(get_string('aicc_forgot_or', 'local_tm_certification'), 'aicc-login__or');
            $html .= \html_writer::start_div('aicc-login__field');
            $html .= \html_writer::tag('label', get_string('email'), ['for' => 'aicc-forgot-email']);
            $html .= \html_writer::empty_tag('input', [
                'type' => 'email',
                'id' => 'aicc-forgot-email',
                'name' => 'email',
                'class' => 'aicc-login__input',
                'autocomplete' => 'email',
            ]);
            $html .= \html_writer::end_div();
            $html .= \html_writer::tag('button', get_string('aicc_forgot_submit', 'local_tm_certification'), [
                'type' => 'submit',
                'class' => 'aicc-btn aicc-btn--primary aicc-login__submit',
            ]);
            $html .= \html_writer::end_tag('form');
        }
        $html .= \html_writer::div(
            \html_writer::link($loginurl, get_string('aicc_forgot_back', 'local_tm_certification'), [
                'class' => 'aicc-btn aicc-btn--ghost aicc-btn--sm',
            ]),
            'aicc-login__links'
        );
        $html .= \html_writer::end_div();
        $html .= \html_writer::end_div();
        $html .= \html_writer::end_div();
        $html .= \html_writer::end_div();
        return $html;
    }
}
