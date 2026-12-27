<?php

declare(strict_types=1);

namespace Shimmie2;

class SiteCaptchaConfig extends ConfigGroup
{
    public const KEY = "site_captcha";

    #[ConfigMeta("Allowed paths: ", ConfigType::STRING, default: "robots.txt,sitemap.xml", input: ConfigInput::TEXTAREA, help:"comma separated, paths *starting* with your input are allowed")]
    public const ALLOWED_PATHS = "captcha_allowed_paths";
    #[ConfigMeta("Whitelisted ips: ", ConfigType::STRING, default: "0.0.0.0/32", input: ConfigInput::TEXTAREA, help:"comma separated, may be in CIDR format")]
    public const ALLOWED_IPS = "captcha_allowed_ips";
    #[ConfigMeta("Whitelisted user agents: ", ConfigType::STRING, default: "", input: ConfigInput::TEXTAREA, help:"comma separated, user agents can be spoofed, use at your own risk")]
    public const ALLOWED_USERAGENTS = "captcha_allowed_uas";
}
