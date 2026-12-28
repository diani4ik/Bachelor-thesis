<?php
// Small helpers that are safe to include on any page (no session, no output).

if (!function_exists('h')) {
    /** HTML-escape a value for page output (prevents XSS) */
    function h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
