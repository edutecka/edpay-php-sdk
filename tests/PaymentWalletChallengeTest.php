<?php

namespace EDPay\Tests;

use EDPay\EDPayClient;
use PHPUnit\Framework\TestCase;

final class PaymentWalletChallengeTest extends TestCase
{
    public function test_private_checkout_starts_wallet_flows_and_can_cancel_with_generation(): void
    {
        $client = new CapturingPartnerEDPayClient();
        $payments = $client->payments();

        $created = $payments->create([
            'amount_minor' => 50000, 'currency' => 'MZN', 'reference' => 'ORDER-10492',
        ], 'ORDER-10492-CREATE');
        $payments->privateCheckout('pay_123', ['method' => 'edpay_wallet'], 'wallet-qr-1');
        $payments->privateCheckout('pay_123', [
            'method' => 'edpay_wallet', 'account_number' => '12345678', 'authorization_mode' => 'device_approval',
        ], 'wallet-account-1');
        $payments->privateCheckout('pay_123', [
            'method' => 'edpay_wallet', 'account_number' => '12345678', 'authorization_mode' => 'email_code',
        ], 'wallet-email-1');
        $payments->getEdpayWalletChallenge('pay_123', 'wpc_123');
        $payments->cancelEdpayWalletChallenge('pay_123', 'wpc_123', 2, 'wallet-cancel-1');

        self::assertSame([
            ['POST', '/v1/payments', ['amount_minor' => 50000, 'currency' => 'MZN', 'reference' => 'ORDER-10492'], 'ORDER-10492-CREATE', true],
            ['POST', '/v1/payments/pay_123/private-checkout', ['method' => 'edpay_wallet'], 'wallet-qr-1', true],
            ['POST', '/v1/payments/pay_123/private-checkout', ['method' => 'edpay_wallet', 'account_number' => '12345678', 'authorization_mode' => 'device_approval'], 'wallet-account-1', true],
            ['POST', '/v1/payments/pay_123/private-checkout', ['method' => 'edpay_wallet', 'account_number' => '12345678', 'authorization_mode' => 'email_code'], 'wallet-email-1', true],
            ['GET', '/v1/payments/pay_123/edpay-wallet-challenges/wpc_123', [], null, true],
            ['DELETE', '/v1/payments/pay_123/edpay-wallet-challenges/wpc_123', ['generation' => 2], 'wallet-cancel-1', true],
        ], $client->calls);
        self::assertSame('wpc_123', $created['data']['edpay_wallet']['challenge_id']);
        self::assertSame('edpay-wallet-payment', $created['data']['edpay_wallet']['qr']['type']);
    }
}

final class CapturingPartnerEDPayClient extends EDPayClient
{
    public array $calls = [];

    public function __construct() {}

    public function request(string $method, string $path, array $data = [], ?string $idempotencyKey = null, bool $authenticated = true): array
    {
        $this->calls[] = [$method, $path, $data, $idempotencyKey, $authenticated];
        return ['data' => ['id' => 'pay_123', 'edpay_wallet' => [
            'challenge_id' => 'wpc_123', 'qr' => ['type' => 'edpay-wallet-payment', 'version' => 1, 'challenge_id' => 'wpc_123'],
            'expires_at' => '2030-01-01T00:00:00Z', 'expires_in_seconds' => 600,
        ]]];
    }
}
