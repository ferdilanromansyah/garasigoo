<?php

if (!function_exists('validate_required')) {
    function validate_required($data, $fields) {
        $errors = [];
        foreach ($fields as $field) {
            if (!isset($data[$field]) || trim((string)$data[$field]) === '') {
                $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required.';
            }
        }
        return $errors;
    }
}

if (!function_exists('validate_email')) {
    function validate_email($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}

if (!function_exists('validate_min_length')) {
    function validate_min_length($value, $min) {
        return mb_strlen((string)$value) >= $min;
    }
}

if (!function_exists('validate_numeric')) {
    function validate_numeric($value) {
        return is_numeric($value);
    }
}

if (!function_exists('validate_in')) {
    function validate_in($value, $allowed) {
        return in_array($value, $allowed, true);
    }
}

if (!function_exists('validate_date')) {
    function validate_date($date) {
        $d = DateTime::createFromFormat('Y-m-d', $date);
        return $d && $d->format('Y-m-d') === $date;
    }
}

if (!function_exists('validate_upload')) {
    function validate_upload($file, $maxSize, $allowedTypes) {
        if (!isset($file['error']) || is_array($file['error'])) {
            return 'Invalid parameters.';
        }
        
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return 'Upload error: ' . $file['error'];
        }

        if ($file['size'] > $maxSize) {
            return 'File size exceeds limit.';
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $ext = $finfo->file($file['tmp_name']);
        
        if (!in_array($ext, $allowedTypes, true)) {
            return 'Invalid file format.';
        }

        return true;
    }
}
