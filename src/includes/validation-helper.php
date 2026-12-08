<?php

/**
 * Shared validation helpers replacing legacy database validation triggers.
 */

if (!function_exists('validateBirthDate')) {
    /**
     * Validate a patient/user birth date (YYYY-MM-DD) and reject future dates.
     *
     * @return array{valid: bool, value: ?string, message: ?string}
     */
    function validateBirthDate(?string $ngaySinh, bool $allowEmpty = true): array
    {
        $trimmed = $ngaySinh !== null ? trim($ngaySinh) : '';
        if ($trimmed === '') {
            if ($allowEmpty) {
                return ['valid' => true, 'value' => null, 'message' => null];
            }
            return ['valid' => false, 'value' => null, 'message' => 'Vui lòng nhập ngày sinh'];
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return ['valid' => false, 'value' => null, 'message' => 'Định dạng ngày sinh không hợp lệ (YYYY-MM-DD)'];
        }

        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed, $tz);
        if (!$parsed || $parsed->format('Y-m-d') !== $trimmed) {
            return ['valid' => false, 'value' => null, 'message' => 'Ngày sinh không tồn tại'];
        }

        $today = new DateTimeImmutable('today', $tz);
        if ($parsed > $today) {
            return ['valid' => false, 'value' => null, 'message' => 'Ngày sinh không được lớn hơn ngày hiện tại'];
        }

        $minDate = $today->modify('-150 years');
        if ($parsed < $minDate) {
            return ['valid' => false, 'value' => null, 'message' => 'Ngày sinh không hợp lệ'];
        }

        return ['valid' => true, 'value' => $trimmed, 'message' => null];
    }
}
