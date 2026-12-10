<?php

namespace Tests\Unit;

use App\Services\Stats\OverdueStatsService;
use App\Services\Stats\StatsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class StatsAmountTest extends TestCase
{
    public function test_every_report_rejects_values_that_javascript_cannot_represent_exactly(): void
    {
        foreach ([[new StatsService, 'amount'], [new OverdueStatsService, 'integerAmount']] as [$service, $name]) {
            $method = new ReflectionMethod($service, $name);
            $this->assertSame(9007199254740991, $method->invoke($service, '9007199254740991'));
            try {
                $method->invoke($service, '9007199254740992');
                $this->fail('Un entier JSON non représentable exactement doit être refusé.');
            } catch (ServiceUnavailableHttpException) {
                $this->assertTrue(true);
            }
        }
    }
}
