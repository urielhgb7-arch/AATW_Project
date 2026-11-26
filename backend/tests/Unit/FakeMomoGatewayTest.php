<?php

namespace Tests\Unit;

use App\Services\MobileMoney\FakeMomoGateway;
use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoGatewayException;
use App\Services\MobileMoney\MomoTransactionStatus;
use Tests\TestCase;

class FakeMomoGatewayTest extends TestCase
{
    public function test_phone_ending_in_99_fails(): void
    {
        $gateway = new FakeMomoGateway;
        $result = $gateway->requestToPay('uuid-fail', 15000, '+22997000099');

        $this->assertTrue($result->accepted);

        $status = $gateway->getTransactionStatus('uuid-fail');

        $this->assertSame(MomoTransactionStatus::FAILED, $status->status);
        $this->assertTrue($status->isFailed());
    }

    public function test_phone_ending_in_00_stays_pending(): void
    {
        $gateway = new FakeMomoGateway;
        $gateway->requestToPay('uuid-pending', 15000, '+22997000000');

        $status = $gateway->getTransactionStatus('uuid-pending');

        $this->assertSame(MomoTransactionStatus::PENDING, $status->status);
        $this->assertFalse($status->isSuccessful());
        $this->assertFalse($status->isFailed());
    }

    public function test_other_phone_succeeds(): void
    {
        $gateway = new FakeMomoGateway;
        $gateway->requestToPay('uuid-ok', 25000, '+22997000042');

        $status = $gateway->getTransactionStatus('uuid-ok');

        $this->assertSame(MomoTransactionStatus::SUCCESSFUL, $status->status);
        $this->assertTrue($status->isSuccessful());
        $this->assertSame(25000, $status->amount);
    }

    public function test_webhook_signature_is_rejected_when_secret_is_empty(): void
    {
        config()->set('momo.webhook_secret', '');

        $gateway = new FakeMomoGateway;

        $this->assertFalse($gateway->verifyWebhookSignature('{"event":"ok"}', 'any-signature'));
    }

    public function test_webhook_signature_validates_valid_hmac(): void
    {
        config()->set('momo.webhook_secret', 'secret-key');
        $payload = '{"external_id":"uuid-1","status":"SUCCESSFUL"}';
        $signature = hash_hmac('sha256', $payload, 'secret-key');

        $gateway = new FakeMomoGateway;

        $this->assertTrue($gateway->verifyWebhookSignature($payload, $signature));
        $this->assertFalse($gateway->verifyWebhookSignature($payload, 'bad-signature'));
    }

    public function test_fake_driver_is_rejected_outside_local_and_testing(): void
    {
        config()->set('momo.driver', 'fake');
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->expectException(MomoGatewayException::class);
            $this->app->make(MobileMoneyGateway::class);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }
}
