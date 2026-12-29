<?php

namespace App\Services;

use RuntimeException;

class FonnteWhatsAppService
{
    private const DEFAULT_ENDPOINT = 'https://api.fonnte.com/send';

    /**
     * Check whether the API token is available without exposing its value.
     */
    public function isConfigured(): bool
    {
        return filled(config('services.fonnte.token'));
    }

    /**
     * Send one personalized WhatsApp message through Fonnte.
     *
     * The target must already be normalized to international Indonesian format
     * (for example: 6281234567890). The token is only read from server config.
     *
     * @return array<string, mixed>
     */
    public function send(string $target, string $message): array
    {
        $token = (string) config('services.fonnte.token');

        if ($token === '') {
            throw new RuntimeException('Fonnte API token belum dikonfigurasi.');
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('Ekstensi PHP cURL belum tersedia di server.');
        }

        if ($target === '' || $message === '') {
            throw new RuntimeException('Nomor tujuan dan isi pesan wajib tersedia.');
        }

        $curl = curl_init();

        if ($curl === false) {
            throw new RuntimeException('Tidak dapat memulai koneksi ke Fonnte.');
        }

        try {
            curl_setopt_array($curl, [
                CURLOPT_URL => config('services.fonnte.endpoint', self::DEFAULT_ENDPOINT),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => '',
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => (int) config('services.fonnte.timeout', 20),
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS => [
                    'target' => $target,
                    'message' => $message,
                ],
                CURLOPT_HTTPHEADER => [
                    'Authorization: ' . $token,
                ],
            ]);

            $responseBody = curl_exec($curl);

            if ($responseBody === false) {
                throw new RuntimeException('Koneksi ke layanan WhatsApp gagal: ' . curl_error($curl));
            }

            $httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $payload = json_decode($responseBody, true);

            if ($httpStatus < 200 || $httpStatus >= 300 || !is_array($payload)) {
                throw new RuntimeException('Fonnte mengembalikan respons HTTP yang tidak valid.');
            }

            $providerStatus = $payload['status'] ?? false;
            $accepted = $providerStatus === true
                || $providerStatus === 1
                || $providerStatus === 'true'
                || $providerStatus === '1';

            if (!$accepted) {
                throw new RuntimeException('Fonnte menolak pengiriman pesan.');
            }

            return $payload;
        } finally {
            curl_close($curl);
        }
    }
}
