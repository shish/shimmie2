<?php

declare(strict_types=1);

namespace Shimmie2;

final class RobotsTxtTest extends ShimmiePHPUnitTestCase
{
    public function testRobots(): void
    {
        $page = self::get_page("robots.txt");
        self::assertStringContainsString("User-agent: *", $page->data);
    }

    public function testCustomContent(): void
    {
        Ctx::$config->set(RobotsTxtConfig::CUSTOM_CONTENT, "User-agent: BadBot\nDisallow: /");
        $page = self::get_page("robots.txt");
        self::assertStringStartsWith("User-agent: *", $page->data);
        self::assertStringEndsWith("\n\nUser-agent: BadBot\nDisallow: /\n", $page->data);

        Ctx::$config->set(RobotsTxtConfig::CUSTOM_CONTENT, "");
        $page = self::get_page("robots.txt");
        self::assertStringNotContainsString("BadBot", $page->data);
        self::assertStringEndsWith("\n", $page->data);
        self::assertStringNotContainsString("\n\n", $page->data);
    }
}
