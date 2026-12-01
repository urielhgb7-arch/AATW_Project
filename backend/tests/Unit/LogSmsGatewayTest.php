<?php

namespace Tests\Unit;

use App\Services\Notifications\LogSmsGateway;
use App\Services\Notifications\SmsGateway;
use App\Services\Notifications\SmsGatewayException;
use Illuminate\Support\Facades\Log;
use ReflectionClass;
use Tests\TestCase;

class LogSmsGatewayTest extends TestCase
{
    public function test_sms_gateway_interface_declares_send_method(): void
    {
        $reflection = new ReflectionClass(SmsGateway::class);

        $this->assertTrue($reflection->isInterface());
        $this->assertTrue($reflection->hasMethod('send'));
    }

    public function test_it_writes_the_sms_to_the_log_instead_of_sending_it(): void
    {
        Log::spy();

        $gateway = new LogSmsGateway;
        $gateway->send('+22990000000', 'Votre paiement de 25 000 FCFA a été reçu.');

        Log::shouldHaveReceived('info')
            ->once()
            ->withArgs(function (string $message, array $context = []): bool {
                return $message === 'SMS simulé (driver log)'
                    && $context['to'] === '+22990000000'
                    && str_contains($context['message'], '25 000 FCFA');
            });
    }

    public function test_it_refuses_an_empty_phone_number(): void
    {
        $this->expectException(SmsGatewayException::class);

        (new LogSmsGateway)->send('   ', 'Message');
    }

    public function test_it_refuses_an_empty_message(): void
    {
        $this->expectException(SmsGatewayException::class);

        (new LogSmsGateway)->send('+22990000000', '  ');
    }
}
