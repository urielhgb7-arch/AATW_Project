<?php

namespace Tests\Unit;

use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoRequestToPayResult;
use App\Services\MobileMoney\MomoTransactionStatus;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class MobileMoneyConfigTest extends TestCase
{
    public function test_momo_config_contains_expected_keys(): void
    {
        $config = require __DIR__.'/../../config/momo.php';

        $this->assertArrayHasKey('driver', $config);
        $this->assertArrayHasKey('environment', $config);
        $this->assertArrayHasKey('base_url', $config);
        $this->assertArrayHasKey('secret_key', $config);
        $this->assertArrayHasKey('default_mode', $config);
        $this->assertArrayHasKey('country', $config);
        $this->assertArrayHasKey('api_user', $config);
        $this->assertArrayHasKey('api_key', $config);
        $this->assertArrayHasKey('subscription_key', $config);
        $this->assertArrayHasKey('callback_url', $config);
        $this->assertArrayHasKey('webhook_secret', $config);
        $this->assertArrayHasKey('currency', $config);
        $this->assertSame([1, 5, 15], $config['polling_delays_minutes']);
    }

    public function test_mobile_money_gateway_interface_declares_required_methods(): void
    {
        $reflection = new ReflectionClass(MobileMoneyGateway::class);

        $this->assertTrue($reflection->isInterface());
        $this->assertTrue($reflection->hasMethod('requestToPay'));
        $this->assertTrue($reflection->hasMethod('getTransactionStatus'));
        $this->assertTrue($reflection->hasMethod('verifyWebhookSignature'));
    }

    public function test_dto_helpers_reflect_transaction_status(): void
    {
        $result = new MomoRequestToPayResult(true, 'pending', 'ref-123');
        $success = new MomoTransactionStatus('uuid-1', MomoTransactionStatus::SUCCESSFUL, 'fin-1', 25000, 'XOF');
        $failed = new MomoTransactionStatus('uuid-2', MomoTransactionStatus::FAILED, reason: 'LOW_BALANCE');

        $this->assertTrue($result->accepted);
        $this->assertTrue($success->isSuccessful());
        $this->assertFalse($success->isFailed());
        $this->assertTrue($failed->isFailed());
    }
}
