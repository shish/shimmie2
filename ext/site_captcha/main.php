<?php

declare(strict_types=1);

namespace Shimmie2;

/** @extends Extension<SiteCaptchaTheme> */
class SiteCaptcha extends Extension
{
    public const KEY = "site_captcha";

    public const CK_PATH_WHITELIST = "captcha_whitelist_paths";
    public const CK_UA_WHITELIST = "captcha_whitelist_uas";
    public const CK_IP_WHITELIST = "captcha_whitelist_ips";
    public const CK_NETWORK_WHITELIST = "captcha_whitelist_networks";

    #[EventListener(priority: 10)]
    public function onPageRequest(PageRequestEvent $event): void
    {
        $image_cookie = Ctx::$page->get_cookie("captcha_image");
        $css_cookie = Ctx::$page->get_cookie("captcha_css");
        $image_token = self::get_token("img");
        $css_token = self::get_token("css");

        if ($event->page_matches("captcha/image", method:"GET")) {
            $this->theme->display_cookie_image("captcha_image", $image_token);
        } elseif ($event->page_matches("captcha/css", method:"GET")) {
            $this->theme->display_cookie_image("captcha_css", $css_token);
        } elseif ($event->page_matches("captcha/check", method:"GET")) { // automatic verification
            if ($image_cookie === $image_token && $css_cookie === $css_token) {
                Ctx::$page->set_redirect(Url::referer_or(make_link(""), ["captcha/check"]));
            } else {
                $this->theme->display_bot($image_token, $css_token);
            }
            $event->stop_processing = true;
        } elseif ($event->page_matches("captcha/verify", method:"POST", authed:false)) { // verification by POST request
            $ref = $event->POST->req("ref");
            $i_tok = $event->POST->req("image_token");
            $c_tok = $event->POST->req("css_token");
            if ($i_tok === $image_token && $c_tok === $css_token) {
                Ctx::$page->add_cookie(
                    "captcha_image",
                    $image_token,
                    time() + 60 * 60 * 24 * 30
                );
                Ctx::$page->add_cookie(
                    "captcha_css",
                    $css_token,
                    time() + 60 * 60 * 24 * 30
                );
            } else {
                throw new UserError("Tokens are incorrect, please try again after refreshing");
            }
            Ctx::$page->set_redirect(Url::parse($ref));
            $event->stop_processing = true;
        } elseif ($image_cookie === $image_token && $css_cookie === $css_token) { // user passed
            $this->theme->display_cookie_refresh();
        } elseif (
            array_any($this->get_allowed_paths(), $event->page_starts_with(...))
            || $this->is_useragent_whitelisted()
            || $this->is_ip_whitelisted()
        ) { // user may bypass
            return;
        } else { // user did not pass
            $this->theme->display_checker();
            $event->stop_processing = true;
        }
    }

    public static function get_token(string $extra = ""): string
    {
        return hash("sha3-256", Network::get_session_ip() . $extra . SysConfig::getSecret());
    }

    /** @return string[] */
    private function get_allowed_paths(): array
    {
        return cache_get_or_set(self::CK_PATH_WHITELIST, function () {
            $rows = explode("\n", Ctx::$config->get(SiteCaptchaConfig::ALLOWED_PATHS) ?: "");
            $rows = array_map(trim(...), $rows);
            return array_filter($rows, fn ($v) => !empty($v));
        }, 60);
    }

    private function is_useragent_whitelisted(): bool
    {
        $uas = cache_get_or_set(self::CK_UA_WHITELIST, function () {
            $rows = explode("\n", Ctx::$config->get(SiteCaptchaConfig::ALLOWED_USERAGENTS) ?: "");
            $rows = array_map(trim(...), $rows);
            return array_filter($rows, fn ($v) => !empty($v));
        }, 60);

        $user_agent = $_SERVER["HTTP_USER_AGENT"] ?: "No UA";
        foreach ($uas as $ua) {
            if (str_contains($ua, $user_agent)) {
                return true;
            }
        }
        return false;
    }

    private function is_ip_whitelisted(): bool
    {
        $ips = Ctx::$cache->get(self::CK_IP_WHITELIST);
        $networks = Ctx::$cache->get(self::CK_NETWORK_WHITELIST);
        if (is_null($ips) || is_null($networks)) {
            $rows = explode("\n", Ctx::$config->get(SiteCaptchaConfig::ALLOWED_IPS) ?: "");

            $ips = []; // regular ips, e.g. 127.0.0.1
            $networks = []; // CIDR format, e.g. 127.0.0.1/24
            foreach ($rows as $ip) {
                $ip = trim($ip);
                if (str_contains($ip, '/')) {
                    $networks[] = $ip;
                } else {
                    $ips[] = $ip;
                }
            }

            Ctx::$cache->set(self::CK_IP_WHITELIST, $ips, 60);
            Ctx::$cache->set(self::CK_NETWORK_WHITELIST, $networks, 60);
        }
        $ip = Network::get_real_ip();
        if (in_array((string)$ip, $ips)) {
            return true;
        }
        foreach ($networks as $range) {
            if (IPRange::parse($range)->contains($ip)) {
                return true;
            }
        }
        return false;
    }
}
