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

    /** Start the default account flow: approve the request in the EDPay account. */
    public function createCheckoutWalletDeviceApproval(string $checkoutToken, string $accountNumber, string $idempotencyKey): array
    {
        return $this->createCheckoutWalletChallenge($checkoutToken, 'device_approval', $idempotencyKey, $accountNumber);
    }

    /** Start account confirmation by email; EDPay does not disclose the verified address. */
    public function createCheckoutWalletEmailCode(string $checkoutToken, string $accountNumber, string $idempotencyKey): array
    {
        return $this->createCheckoutWalletChallenge($checkoutToken, 'email_code', $idempotencyKey, $accountNumber);
    }

    /** Start QR authorization. The API returns QR JSON; render it with your own QR library. */
    public function createCheckoutWalletQrChallenge(string $checkoutToken, string $idempotencyKey): array
    {
        return $this->createCheckoutWalletChallenge($checkoutToken, 'totp_code', $idempotencyKey);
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

    /** Start invoice account approval in the payer's EDPay account. */
    public function createInvoiceWalletDeviceApproval(string $invoiceLinkId, string $accountNumber, string $idempotencyKey): array
    {
        return $this->createInvoiceWalletChallenge($invoiceLinkId, 'device_approval', $idempotencyKey, $accountNumber);
    }

    /** Start invoice account confirmation by email without disclosing the address. */
    public function createInvoiceWalletEmailCode(string $invoiceLinkId, string $accountNumber, string $idempotencyKey): array
    {
        return $this->createInvoiceWalletChallenge($invoiceLinkId, 'email_code', $idempotencyKey, $accountNumber);
    }

    /** Start invoice QR authorization; render the returned QR metadata with your own QR library. */
    public function createInvoiceWalletQrChallenge(string $invoiceLinkId, string $idempotencyKey): array
    {
        return $this->createInvoiceWalletChallenge($invoiceLinkId, 'totp_code', $idempotencyKey);
    }

    /** Resend the same active code without rotating its challenge, expiry, or attempt counter. */
    public function resendCheckoutWalletEmailCode(string $checkoutToken, string $challengeId, int $generation): array
    {
        return $this->resendHostedWalletEmailCode(
            '/v1/payments/checkouts/' . rawurlencode($checkoutToken) . '/edpay-wallet/challenge/resend',
            $challengeId,
            $generation
        );
    }

    /** Resend the same active invoice email code using its current generation. */
    public function resendInvoiceWalletEmailCode(string $invoiceLinkId, string $challengeId, int $generation): array
    {
        return $this->resendHostedWalletEmailCode(
            '/v1/invoices/checkouts/' . rawurlencode($invoiceLinkId) . '/edpay-wallet/challenge/resend',
            $challengeId,
            $generation
        );
    }

    private function resendHostedWalletEmailCode(string $path, string $challengeId, int $generation): array
    {
        if (trim($challengeId) === '' || $generation < 1) {
            throw new \InvalidArgumentException('A challenge ID and positive generation are required.');
        }
        return $this->client->request(
            'POST',
            $path,
            ['challenge_id' => $challengeId, 'generation' => $generation],
            null,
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
        if (!in_array($authorizationMode, ['device_approval', 'email_code', 'totp_code'], true)) {
            throw new \InvalidArgumentException('Use device_approval, email_code, or totp_code.');
        }
        if (in_array($authorizationMode, ['device_approval', 'email_code'], true) && ($accountNumber === null || !preg_match('/^[0-9]{8,16}$/D', $accountNumber))) {
            throw new \InvalidArgumentException('Account confirmation requires an 8 to 16 digit EDPay account number.');
        }
        if ($authorizationMode === 'totp_code' && $accountNumber !== null) {
            throw new \InvalidArgumentException('QR confirmation must omit the account number.');
        }
    }
}
