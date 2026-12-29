<?php

declare(strict_types=1);

namespace Shimmie2;

final class RobotsTxtConfig extends ConfigGroup
{
    public const KEY = "robots_txt";

    #[ConfigMeta("Canonical domain", ConfigType::STRING, default: null, advanced: true, help: "If set, requests to this site via other domains will be blocked")]
    public const CANONICAL_DOMAIN = "robots_txt_canonical_domain";

    #[ConfigMeta("Custom content", ConfigType::STRING, input: ConfigInput::TEXTAREA, default: null, advanced: true, help: "Custom content to append to robots.txt")]
    public const CUSTOM_CONTENT = "robots_txt_custom_content";
}
