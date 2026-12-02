<?php

namespace App\Support;

use App\Models\BankAccount;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Throwable;

class UpiPaymentQr
{
    public static function payload(?BankAccount $bank, float $amount, string $note): ?string
    {
        if (! $bank) {
            return null;
        }

        $upiId = trim((string) ($bank->upi_id ?? ''));
        if ($upiId === '' || ! str_contains($upiId, '@')) {
            return null;
        }

        $payeeName = trim((string) ($bank->upi_name ?: $bank->account_holder ?: 'Payee'));
        $amount = max(0, round($amount, 2));
        $note = trim($note);

        $query = http_build_query([
            'pa' => $upiId,
            'pn' => $payeeName,
            'am' => number_format($amount, 2, '.', ''),
            'cu' => 'INR',
            'tn' => $note !== '' ? $note : 'Invoice payment',
        ], '', '&', PHP_QUERY_RFC3986);

        return 'upi://pay?'.$query;
    }

    public static function pngDataUri(?BankAccount $bank, float $amount, string $note, int $size = 120): ?string
    {
        $payload = self::payload($bank, $amount, $note);
        if ($payload === null) {
            return null;
        }

        try {
            $png = self::pngFromPayload($payload, $size);

            return $png !== null ? 'data:image/png;base64,'.base64_encode($png) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function pngFromPayload(string $payload, int $size): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $qrCode = Encoder::encode($payload, ErrorCorrectionLevel::M());
        $matrix = $qrCode->getMatrix();
        $modules = $matrix->getWidth();
        $marginModules = 1;
        $totalModules = $modules + (2 * $marginModules);
        $scale = max(1, (int) floor($size / $totalModules));
        $pixelSize = $totalModules * $scale;

        $image = imagecreatetruecolor($pixelSize, $pixelSize);
        if ($image === false) {
            return null;
        }

        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefilledrectangle($image, 0, 0, $pixelSize, $pixelSize, $white);

        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix->get($x, $y) !== 1) {
                    continue;
                }

                $x1 = ($x + $marginModules) * $scale;
                $y1 = ($y + $marginModules) * $scale;
                imagefilledrectangle($image, $x1, $y1, $x1 + $scale - 1, $y1 + $scale - 1, $black);
            }
        }

        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);

        return $png === false ? null : $png;
    }
}
