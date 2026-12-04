<?php

namespace EDPay\Tests;

use EDPay\EDPayClient;
use EDPay\Resources\PublicResource;
use PHPUnit\Framework\TestCase;

final class PublicWalletChallengeTest extends TestCase
{
    public function test_wallet_challenge_modes_match_confirmation_interface(): void
    {
        $resource = new PublicResource(new CapturingEDPayClient());

        try {
            $resource->createCheckoutWalletChallenge(str_repeat('a', 64), 'email_code', 'wallet-1');
            self::fail('Email-code confirmation must require an account number.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('requires an 8 to 16 digit EDPay account number', $exception->getMessage());
        }

        try {
            $resource->createInvoiceWalletChallenge('plink_' . str_repeat('b', 32), 'totp_code', 'wallet-2', '12345678');
            self::fail('QR confirmation must omit the account number.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('must omit the account number', $exception->getMessage());
        }
    }

    public function test_payment_challenge_uses_public_route_without_partner_authentication(): void
    {
        $client = new CapturingEDPayClient();
        $resource = new PublicResource($client);

        $resource->createCheckoutWalletChallenge(str_repeat('a', 64), 'totp_code', 'wallet-1');

        self::assertSame([
            'POST',
            '/v1/payments/checkouts/' . str_repeat('a', 64) . '/edpay-wallet/challenge',
            ['authorization_mode' => 'totp_code'],
            'wallet-1',
            false,
        ], $client->calls[0]);
    }

    public function test_invoice_and_code_confirmation_use_public_routes(): void
    {
        $client = new CapturingEDPayClient();
        $resource = new PublicResource($client);

        $resource->createInvoiceWalletChallenge('plink_' . str_repeat('b', 32), 'email_code', 'invoice-1', '12345678');
        $resource->confirmWalletChallengeCode('wpc_123', 2, '12345678', 'confirm-1');

        self::assertSame([
            'POST',
            '/v1/invoices/checkouts/plink_' . str_repeat('b', 32) . '/edpay-wallet/challenge',
            ['authorization_mode' => 'email_code', 'account_number' => '12345678'],
            'invoice-1',
            false,
        ], $client->calls[0]);
        self::assertSame([
            'POST',
            '/v1/payments/edpay-wallet/confirm-code',
            ['challenge_id' => 'wpc_123', 'generation' => 2, 'confirmation_code' => '12345678'],
            'confirm-1',
            false,
        ], $client->calls[1]);
    }

    public function test_hosted_challenge_cancellation_uses_public_token_routes(): void
    {
        $client = new CapturingEDPayClient();
        $resource = new PublicResource($client);

        $resource->cancelCheckoutWalletChallenge(str_repeat('c', 64), 'wpc_payment', 3, 'cancel-payment-1');
        $resource->cancelInvoiceWalletChallenge('plink_' . str_repeat('d', 32), 'wpc_invoice', 2, 'cancel-invoice-1');

        self::assertSame([
            'POST',
            '/v1/payments/checkouts/' . str_repeat('c', 64) . '/edpay-wallet/challenge/cancel',
            ['challenge_id' => 'wpc_payment', 'generation' => 3],
            'cancel-payment-1',
            false,
        ], $client->calls[0]);
        self::assertSame([
            'POST',
            '/v1/invoices/checkouts/plink_' . str_repeat('d', 32) . '/edpay-wallet/challenge/cancel',
            ['challenge_id' => 'wpc_invoice', 'generation' => 2],
            'cancel-invoice-1',
            false,
        ], $client->calls[1]);
    }

    public function test_device_email_qr_and_resend_use_current_public_contract(): void
    {
        $client = new CapturingEDPayClient();
        $resource = new PublicResource($client);

        $resource->createCheckoutWalletDeviceApproval(str_repeat('a', 64), '12345678', 'device-1');
        $resource->createInvoiceWalletEmailCode('plink_' . str_repeat('b', 32), '12345678', 'email-1');
        $resource->createCheckoutWalletQrChallenge(str_repeat('a', 64), 'qr-1');
        $resource->resendCheckoutWalletEmailCode(str_repeat('a', 64), 'wpc_123', 2);
        $resource->resendInvoiceWalletEmailCode('plink_' . str_repeat('b', 32), 'wpc_456', 3);

        self::assertSame([
            'POST', '/v1/payments/checkouts/' . str_repeat('a', 64) . '/edpay-wallet/challenge',
            ['authorization_mode' => 'device_approval', 'account_number' => '12345678'], 'device-1', false,
        ], $client->calls[0]);
        self::assertSame([
            'POST', '/v1/invoices/checkouts/plink_' . str_repeat('b', 32) . '/edpay-wallet/challenge',
            ['authorization_mode' => 'email_code', 'account_number' => '12345678'], 'email-1', false,
        ], $client->calls[1]);
        self::assertSame([
            'POST', '/v1/payments/checkouts/' . str_repeat('a', 64) . '/edpay-wallet/challenge',
            ['authorization_mode' => 'totp_code'], 'qr-1', false,
        ], $client->calls[2]);
        self::assertSame([
            'POST', '/v1/payments/checkouts/' . str_repeat('a', 64) . '/edpay-wallet/challenge/resend',
            ['challenge_id' => 'wpc_123', 'generation' => 2], null, false,
        ], $client->calls[3]);
        self::assertSame([
            'POST', '/v1/invoices/checkouts/plink_' . str_repeat('b', 32) . '/edpay-wallet/challenge/resend',
            ['challenge_id' => 'wpc_456', 'generation' => 3], null, false,
        ], $client->calls[4]);
    }
}

final class CapturingEDPayClient extends EDPayClient
{
    public array $calls = [];

    public function __construct() {}

    public function request(string $method, string $path, array $data = [], ?string $idempotencyKey = null, bool $authenticated = true): array
    {
        $this->calls[] = [$method, $path, $data, $idempotencyKey, $authenticated];
        return [];
    }
}
