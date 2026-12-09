<?php

namespace App\Core;

class Validator
{
    public static function required($data, $fields)
    {
        $errors = array();
        foreach ($fields as $field => $label) {
            if (!isset($data[$field]) || trim((string) $data[$field]) === '') {
                $errors[$field] = $label . ' la bat buoc.';
            }
        }
        return $errors;
    }

    public const MAX_DONG = 999999999999;

    public static function wholeDong($value, $label, $minimum = 0)
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]{1,12}$/D', (string) $value) || (int) $value < $minimum) {
            return $label . ' phải là số nguyên từ ' . $minimum . ' đến ' . number_format(self::MAX_DONG, 0, ',', '.') . ' đồng.';
        }
        return null;
    }

    public static function positiveNumber($value, $label, $allowZero = true)
    {
        if (!is_numeric($value) || ($allowZero ? $value < 0 : $value <= 0)) {
            return $label . ($allowZero ? ' khong duoc am.' : ' phai lon hon 0.');
        }
        return null;
    }
}

