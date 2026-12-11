<?php

declare(strict_types=1);

namespace Shimmie2;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class MetricsOTLPTest extends ShimmiePHPUnitTestCase
{
    public function testLogSiteMetrics(): void
    {
        $e = send_event(new LogSiteMetricsEvent());
        self::assertInstanceOf(LogSiteMetricsEvent::class, $e);
    }

    public function testLogSiteMetricsCommand(): void
    {
        $app = new CliApp();
        send_event(new CliGenEvent($app));

        $tester = new CommandTester($app->find("metrics:log-site"));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
    }
}
