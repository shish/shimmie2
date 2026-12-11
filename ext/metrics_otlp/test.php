<?php

declare(strict_types=1);

namespace Shimmie2;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class MetricsOTLPTest extends ShimmiePHPUnitTestCase
{
    public function testLogGlobalMetrics(): void
    {
        $e = send_event(new LogGlobalMetricsEvent());
        self::assertInstanceOf(LogGlobalMetricsEvent::class, $e);
    }

    public function testLogGlobalMetricsCommand(): void
    {
        $app = new CliApp();
        send_event(new CliGenEvent($app));

        $tester = new CommandTester($app->find("metrics:log-globals"));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
    }
}
