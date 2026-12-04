<?php

namespace App\Support;

use App\Models\MessageTemplate;

class MessageText
{
    public const TOKEN = '/\{\{([^{}\r\n]*)\}\}/u';

    public static function render(MessageTemplate $template, array $values): array
    {
        $used = [];
        $missing = [];
        $allowed = $template->allowed_variables ?? array_keys(MessageTemplate::VARIABLES);
        $message = preg_replace_callback(self::TOKEN, function (array $match) use ($values, &$used, &$missing, $allowed): string {
            $name = trim($match[1]);
            $used[] = $name;
            if (in_array($name, $allowed, true) && filled($values[$name] ?? null)) {
                return (string) $values[$name];
            }
            $missing[] = $name;

            return $match[0];
        }, $template->body) ?? $template->body;

        return ['message' => $message, 'missing' => array_unique($missing), 'used' => array_unique($used)];
    }
}
