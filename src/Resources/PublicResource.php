<?php

namespace EDPay\Resources;

use EDPay\EDPayClient;

class PublicResource
{
    protected EDPayClient $client;

    public function __construct(EDPayClient $client) { $this->client = $client; }

    public function listPaymentMethods(): array
    {
        return $this->client->request('GET', '/v1/public/payment-methods', [], null, false);
    }

    /** Start EDPay Wallet authorization for a hosted payment checkout token. */
    public function createCheckoutWalletChallenge(string $checkoutToken, string $authorizationMode, string $idempotencyKey, ?string $accountNumber = null): array
    {
        $this->validateWalletChallenge($authorizationMode, $accountNumber);
        $payload = ['authorization_mode' => $authorizationMode];
        if ($accountNumber !== null) {
            $payload['account_number'] = $accountNumber;
        }
        return $this->client->request(
            'POST',
            '/v1/payments/checkouts/' . rawurlencode($checkoutToken) . '/edpay-wallet/challenge',
            $payload,
            $idempotencyKey,
            false
        );
    }

    /** Start EDPay Wallet authorization for an issued invoice checkout link. */
    public function createInvoiceWalletChallenge(string $invoiceLinkId, string $authorizationMode, string $idempotencyKey, ?string $accountNumber = null): array
    {
        $this->validateWalletChallenge($authorizationMode, $accountNumber);
        $payload = ['authorization_mode' => $authorizationMode];
        if ($accountNumber !== null) {
            $payload['account_number'] = $accountNumber;
        }
        return $this->client->request(
            'POST',
            '/v1/invoices/checkouts/' . rawurlencode($invoiceLinkId) . '/edpay-wallet/challenge',
            $payload,
            $idempotencyKey,
            false
        );
    }

    /** Cancel a buyer-scoped EDPay Wallet challenge for a hosted payment checkout. */
    public function cancelCheckoutWalletChallenge(string $checkoutToken, string $challengeId, int $generation, string $idempotencyKey): array
    {
        return $this->client->request(
            'POST',
            '/v1/payments/checkouts/' . rawurlencode($checkoutToken) . '/edpay-wallet/challenge/cancel',
            ['challenge_id' => $challengeId, 'generation' => $generation],
            $idempotencyKey,
            false
        );
    }

    /** Cancel a buyer-scoped EDPay Wallet challenge for a hosted invoice checkout. */
    public function cancelInvoiceWalletChallenge(string $invoiceLinkId, string $challengeId, int $generation, string $idempotencyKey): array
    {
        return $this->client->request(
            'POST',
            '/v1/invoices/checkouts/' . rawurlencode($invoiceLinkId) . '/edpay-wallet/challenge/cancel',
            ['challenge_id' => $challengeId, 'generation' => $generation],
            $idempotencyKey,
            false
        );
    }

    /** Confirm a payer's 8-digit EDPay Wallet panel code; partner keys are omitted. */
    public function confirmWalletChallengeCode(string $challengeId, int $generation, string $confirmationCode, string $idempotencyKey): array
    {
        return $this->client->request(
            'POST',
            '/v1/payments/edpay-wallet/confirm-code',
            ['challenge_id' => $challengeId, 'generation' => $generation, 'confirmation_code' => $confirmationCode],
            $idempotencyKey,
            false
        );
    }

    private function validateWalletChallenge(string $authorizationMode, ?string $accountNumber): void
    {
        if ($authorizationMode === 'email_code' && $accountNumber === null) {
            throw new \InvalidArgumentException('Email-code confirmation requires an EDPay account number.');
        }
        if ($authorizationMode === 'totp_code' && $accountNumber !== null) {
            throw new \InvalidArgumentException('QR confirmation must omit the account number.');
        }
    }
}
