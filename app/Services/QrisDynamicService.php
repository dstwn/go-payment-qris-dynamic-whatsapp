<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * QRIS Dynamic Payment Generator
 * 
 * Converts static QRIS to dynamic QRIS with specified amount
 * Based on: https://github.com/verssache/qris-dinamis
 */
class QrisDynamicService
{
    /**
     * Generate dynamic QRIS with specified amount
     * 
     * @param string $staticQris Static QRIS code
     * @param int $amount Payment amount in Rupiah
     * @param array|null $fee Optional fee configuration ['type' => 'fixed|percent', 'value' => amount]
     * @return string Dynamic QRIS code
     */
    public function generateDynamicQris(string $staticQris, int $amount, ?array $fee = null): string
    {
        try {
            // Remove existing CRC (last 4 characters)
            $qrisWithoutCrc = substr($staticQris, 0, -4);
            
            // Change from static (010211) to dynamic (010212)
            $step1 = str_replace("010211", "010212", $qrisWithoutCrc);
            
            // Split by merchant category (5802ID)
            $parts = explode("5802ID", $step1);
            
            // Build amount tag (54 = Transaction Amount)
            $amountString = (string) $amount;
            $amountTag = "54" . sprintf("%02d", strlen($amountString)) . $amountString;
            
            // Add fee if specified
            $feeTag = '';
            if ($fee !== null && isset($fee['type'], $fee['value'])) {
                $feeTag = $this->buildFeeTag($fee['type'], $fee['value']);
            }
            
            // Reconstruct QRIS
            $qrisData = trim($parts[0]) . $amountTag . $feeTag . "5802ID" . trim($parts[1]);
            
            // Calculate and append CRC16
            $crc = $this->calculateCRC16($qrisData);
            $dynamicQris = $qrisData . $crc;
            
            Log::info('Dynamic QRIS generated', [
                'amount' => $amount,
                'fee' => $fee,
                'original_length' => strlen($staticQris),
                'dynamic_length' => strlen($dynamicQris),
            ]);
            
            return $dynamicQris;
        } catch (\Throwable $e) {
            Log::error('Failed to generate dynamic QRIS', [
                'error' => $e->getMessage(),
                'amount' => $amount,
            ]);
            throw $e;
        }
    }
    
    /**
     * Build fee tag based on type
     * 
     * @param string $type 'fixed' for Rupiah, 'percent' for percentage
     * @param int|float $value Fee value
     * @return string Fee tag
     */
    protected function buildFeeTag(string $type, $value): string
    {
        $valueString = (string) $value;
        
        // 55 = Tip or Convenience Indicator
        // 02 = Fixed consumer convenience fee
        // 03 = Percentage convenience fee
        if ($type === 'fixed') {
            // 5502 = Fixed fee, 02 = sub-tag for fixed, 56 = value tag
            return "55020256" . sprintf("%02d", strlen($valueString)) . $valueString;
        } elseif ($type === 'percent') {
            // 5502 = Percentage fee, 03 = sub-tag for percent, 57 = value tag
            return "55020357" . sprintf("%02d", strlen($valueString)) . $valueString;
        }
        
        return '';
    }
    
    /**
     * Calculate CRC16-CCITT checksum
     * 
     * @param string $data QRIS data without CRC
     * @return string 4-character hex CRC
     */
    protected function calculateCRC16(string $data): string
    {
        $crc = 0xFFFF;
        $length = strlen($data);
        
        for ($c = 0; $c < $length; $c++) {
            $crc ^= ord($data[$c]) << 8;
            
            for ($i = 0; $i < 8; $i++) {
                if ($crc & 0x8000) {
                    $crc = ($crc << 1) ^ 0x1021;
                } else {
                    $crc = $crc << 1;
                }
            }
        }
        
        $hex = $crc & 0xFFFF;
        $hex = strtoupper(dechex($hex));
        
        // Pad with zero if needed
        if (strlen($hex) == 3) {
            $hex = "0" . $hex;
        }
        
        return $hex;
    }
    
    /**
     * Validate if QRIS is static (can be converted to dynamic)
     * 
     * @param string $qris QRIS code to check
     * @return bool True if static QRIS
     */
    public function isStaticQris(string $qris): bool
    {
        // Static QRIS contains "010211"
        return str_contains($qris, "010211");
    }
    
    /**
     * Validate if QRIS is dynamic
     * 
     * @param string $qris QRIS code to check
     * @return bool True if dynamic QRIS
     */
    public function isDynamicQris(string $qris): bool
    {
        // Dynamic QRIS contains "010212"
        return str_contains($qris, "010212");
    }
    
    /**
     * Extract amount from dynamic QRIS if present
     * 
     * @param string $qris Dynamic QRIS code
     * @return int|null Amount in Rupiah, null if not found
     */
    public function extractAmountFromQris(string $qris): ?int
    {
        // Tag 54 contains the transaction amount
        if (preg_match('/54(\d{2})(\d+)/', $qris, $matches)) {
            $length = (int) $matches[1];
            $amount = substr($matches[2], 0, $length);
            return (int) $amount;
        }
        
        return null;
    }
}
