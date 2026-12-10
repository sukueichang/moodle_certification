<?php
/**
 * Login-page language choice.
 *
 * Site language, browser autodetect, and a pre-filled session lang are not a
 * user choice. Only an explicit switch (langset=1) or the choice cookie is.
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class login_language {

    const COOKIE = 'aicc_lang_choice';

    /**
     * @return string[]
     */
    public static function allowed(): array {
        return ['zh_tw', 'en'];
    }

    public static function is_allowed(string $lang): bool {
        return in_array($lang, self::allowed(), true);
    }

    /**
     * @param string|null $langparam Request lang
     * @param string|null $cookie Choice cookie
     * @param bool $explicit True only when the user used the language control (langset=1)
     */
    public static function resolve(?string $langparam, ?string $cookie, bool $explicit): string {
        $langparam = $langparam === null ? '' : $langparam;
        $cookie = $cookie === null ? '' : $cookie;
        if ($explicit && self::is_allowed($langparam)) {
            return $langparam;
        }
        if (self::is_allowed($cookie)) {
            return $cookie;
        }
        return 'zh_tw';
    }

    /**
     * Persist an explicit choice in the browser. Not a user-profile write.
     */
    public static function persist_choice(string $lang): void {
        global $CFG;
        if (!self::is_allowed($lang)) {
            return;
        }
        $path = !empty($CFG->sessioncookiepath) ? $CFG->sessioncookiepath : '/';
        $domain = !empty($CFG->sessioncookiedomain) ? $CFG->sessioncookiedomain : '';
        $secure = !empty($CFG->cookiesecure);
        setcookie(self::COOKIE, $lang, time() + (365 * 24 * 60 * 60), $path, $domain, $secure, true);
        $_COOKIE[self::COOKIE] = $lang;
    }
}
