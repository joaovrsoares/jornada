<?php

declare(strict_types=1);

$wire = strtolower((string) ($_ENV['AI_WIRE'] ?? 'openai'));
$padroes = $wire === 'anthropic'
    ? ['endpoint' => 'https://api.anthropic.com/v1/messages', 'model' => 'claude-3-5-sonnet-latest']
    : ['endpoint' => 'https://api.deepseek.com/chat/completions', 'model' => 'deepseek-flash'];

return [
    'enabled' => filter_var($_ENV['AI_ENABLED'] ?? true, FILTER_VALIDATE_BOOL),
    'wire' => $wire,
    'endpoint' => trim((string) ($_ENV['AI_ENDPOINT'] ?? '')) ?: $padroes['endpoint'],
    'model' => trim((string) ($_ENV['AI_MODEL'] ?? '')) ?: $padroes['model'],
    'api_key' => trim((string) ($_ENV['AI_API_KEY'] ?? '')),
    'anthropic_version' => trim((string) ($_ENV['AI_ANTHROPIC_VERSION'] ?? '2023-06-01')),
    'max_tokens' => max(256, (int) ($_ENV['AI_MAX_TOKENS'] ?? 8000)),
    'timeout' => max(10, (int) ($_ENV['AI_TIMEOUT'] ?? 75)),
    'max_pdf_text_pages' => max(1, (int) ($_ENV['AI_MAX_PDF_TEXT_PAGES'] ?? 10)),
    'max_pdf_image_pages' => max(1, (int) ($_ENV['AI_MAX_PDF_IMAGE_PAGES'] ?? 3)),
    'max_upload_mb' => max(1, (int) ($_ENV['AI_MAX_UPLOAD_MB'] ?? 10)),
    'max_text_chars' => max(1000, (int) ($_ENV['AI_MAX_TEXT_CHARS'] ?? 200000)),
    'rate_limit_per_hour' => max(0, (int) ($_ENV['AI_RATE_LIMIT_PER_HOUR'] ?? 5)),
    'pdf_dpi' => max(96, (int) ($_ENV['AI_PDF_DPI'] ?? 150)),
    'json_mode' => filter_var($_ENV['AI_JSON_MODE'] ?? true, FILTER_VALIDATE_BOOL),
    'disable_thinking' => filter_var($_ENV['AI_DISABLE_THINKING'] ?? false, FILTER_VALIDATE_BOOL),
];
