<?php

declare(strict_types=1);

namespace Shimmie2;

final class SiteCaptchaTest extends ShimmiePHPUnitTestCase
{
    public function testCookies(): void
    {
        Ctx::$config->set(SiteCaptchaConfig::ALLOWED_IPS, "0");
        self::get_page("post/list");
        self::assert_text("Captcha verification");

        $image_token = SiteCaptcha::get_token("img");
        $css_token = SiteCaptcha::get_token("css");

        /* Automated check */
        self::request("GET", "captcha/check", cookies: ['shm_captcha_image' => $image_token, 'shm_captcha_css' => $css_token]);
        self::assert_response(302);

        self::get_page("captcha/check");
        self::assert_text("Automatic captcha failed");

        /* Always check */
        self::request("GET", "post/list", cookies: ['shm_captcha_image' => $image_token, 'shm_captcha_css' => $css_token]);
        self::assert_no_text("Captcha verification");

        self::request("GET", "post/list", cookies: ['shm_captcha_image' => $image_token, 'shm_captcha_css' => ""]);
        self::assert_text("Captcha verification");

        /* Manual check */
        self::post_page("captcha/verify", [
            'ref' => "/",
            'image_token' => $image_token,
            'css_token' => $css_token
        ]);
        self::assert_response(302);

        try {
            self::post_page("captcha/verify", [
            'ref' => "/",
            'image_token' => '',
            'css_token' => $css_token
        ]);
        } catch (UserError $e) {
            self::assertStringContainsString("Tokens are incorrect", $e->getMessage());
        }

    }
    public function testWhitelists(): void
    {
        /* IP addresses */
        Ctx::$config->set(SiteCaptchaConfig::ALLOWED_IPS, "127.0.0.1\n 127.1.0.0/24 ");
        $_SERVER['REMOTE_ADDR'] = "127.0.0.1";
        self::get_page("post/list");
        self::assert_no_text("Captcha verification");

        $_SERVER['REMOTE_ADDR'] = "127.1.0.1";
        self::get_page("post/list");
        self::assert_no_text("Captcha verification");

        $_SERVER['REMOTE_ADDR'] = "127.2.0.1";
        self::get_page("post/list");
        self::assert_text("Captcha verification");

        /* User agents */
        Ctx::$cache->delete(SiteCaptcha::CK_UA_WHITELIST);
        Ctx::$config->set(SiteCaptchaConfig::ALLOWED_USERAGENTS, "test/1\n testbot/2.0 ");
        $_SERVER["HTTP_USER_AGENT"] = "testbot/2.0";
        self::get_page("post/list");
        self::assert_no_text("Captcha verification");

        $_SERVER["HTTP_USER_AGENT"] = "bottest/2.0";
        self::get_page("post/list");
        self::assert_text("Captcha verification");

        $_SERVER["HTTP_USER_AGENT"] = "";
        self::get_page("post/list");
        self::assert_text("Captcha verification");

        /* Paths (failed case already tested)*/
        self::get_page("robots.txt");
        self::assert_no_text("Captcha verification");
    }
}
