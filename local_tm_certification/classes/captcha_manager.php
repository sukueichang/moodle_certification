<?php
/**
 * Session-bound image CAPTCHA for public account lookup (no third party).
 *
 * @package    local_tm_certification
 */

namespace local_tm_certification;

defined('MOODLE_INTERNAL') || die();

class captcha_manager {

    public const SESSION_KEY = 'tm_cert_acctq_captcha';
    public const TTL_SECONDS = 300;

    /**
     * Create a new challenge; invalidates previous.
     *
     * @return array{token:string,expires:int}
     */
    public static function issue(): array {
        global $SESSION;
        $answer = self::random_answer(5);
        $token = random_string(32);
        $expires = time() + self::TTL_SECONDS;
        $SESSION->{self::SESSION_KEY} = [
            'token' => $token,
            'answer' => $answer,
            'expires' => $expires,
            'used' => 0,
        ];
        return ['token' => $token, 'expires' => $expires];
    }

    /**
     * @return string normalised answer or ''
     */
    public static function peek_answer_for_image(string $token): string {
        global $SESSION;
        $data = isset($SESSION->{self::SESSION_KEY}) ? $SESSION->{self::SESSION_KEY} : null;
        if (!is_array($data)) {
            return '';
        }
        if (empty($data['token']) || !hash_equals((string)$data['token'], $token)) {
            return '';
        }
        if (!empty($data['used']) || (int)$data['expires'] < time()) {
            return '';
        }
        return (string)$data['answer'];
    }

    /**
     * Validate user input; consume on success or failure once presented.
     */
    public static function verify(string $token, string $input, bool $consume = true): bool {
        global $SESSION;
        $data = isset($SESSION->{self::SESSION_KEY}) ? $SESSION->{self::SESSION_KEY} : null;
        if (!is_array($data)) {
            return false;
        }
        if (empty($data['token']) || !hash_equals((string)$data['token'], $token)) {
            return false;
        }
        if (!empty($data['used']) || (int)$data['expires'] < time()) {
            return false;
        }
        $ok = hash_equals(
            \core_text::strtoupper((string)$data['answer']),
            \core_text::strtoupper(trim($input))
        );
        if ($consume) {
            $data['used'] = 1;
            $SESSION->{self::SESSION_KEY} = $data;
        }
        return $ok;
    }

    /**
     * Render PNG binary for the current answer (GD required).
     *
     * @return string|null binary PNG
     */
    public static function render_png(string $token): ?string {
        return self::render_png_from_answer(self::peek_answer_for_image($token));
    }

    /**
     * Shared PNG renderer for session-bound challenges.
     *
     * @return string|null binary PNG
     */
    public static function render_png_from_answer(string $answer): ?string {
        if ($answer === '' || !function_exists('imagecreatetruecolor')) {
            return null;
        }
        $w = 140;
        $h = 48;
        $img = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($img, 245, 245, 245);
        $fg = imagecolorallocate($img, 30, 30, 30);
        $noise = imagecolorallocate($img, 180, 180, 180);
        imagefilledrectangle($img, 0, 0, $w, $h, $bg);
        for ($i = 0; $i < 40; $i++) {
            imagesetpixel($img, rand(0, $w - 1), rand(0, $h - 1), $noise);
        }
        for ($i = 0; $i < 4; $i++) {
            imageline($img, rand(0, $w), rand(0, $h), rand(0, $w), rand(0, $h), $noise);
        }
        $len = strlen($answer);
        for ($i = 0; $i < $len; $i++) {
            $x = 12 + $i * 24 + rand(-2, 2);
            $y = rand(14, 22);
            imagestring($img, 5, $x, $y, $answer[$i], $fg);
        }
        ob_start();
        imagepng($img);
        $bin = ob_get_clean();
        imagedestroy($img);
        return $bin === false ? null : $bin;
    }

    /**
     * @return string
     */
    public static function make_answer(int $len = 5): string {
        return self::random_answer($len);
    }

    private static function random_answer(int $len): string {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        $max = strlen($alphabet) - 1;
        for ($i = 0; $i < $len; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }
}
