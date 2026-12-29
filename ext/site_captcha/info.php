<?php

declare(strict_types=1);

namespace Shimmie2;

class SiteCaptchaInfo extends ExtensionInfo
{
    public const KEY = "site_captcha";

    public string $key = self::KEY;
    public string $name = "Site Captcha";
    public string $url = "https://findafox.net";
    public array $authors = ["Mjokfox" => "mailto:mjokfox@findafox.net"];
    public string $license = self::LICENSE_GPLV2;
    public ExtensionCategory $category = ExtensionCategory::ADMIN;
    public string $description = "Keeps lazy bots out by checking the browser";
    public ?string $documentation = "To pass, a user must: load an image from an <img> tag; load an image from a css rule; and persist cookies";
}
