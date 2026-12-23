<?php
declare(strict_types=1);

/**
 * Server-side AI chat proxy for CarrotHost static hosting.
 * Keeps GEMINI_API_KEY / OPENAI_API_KEY strictly on the server.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');

function ch_json(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ch_json(405, ['status' => 'error', 'message' => 'Method not allowed']);
}

function ch_ai_config(): array
{
    $cfg = [
        'api_key' => '',
        'model' => 'gemini-2.0-flash',
        'openai_api_key' => '',
        'rate_limit' => 20,
    ];

    $localFile = __DIR__ . '/ai-config.local.php';
    if (is_file($localFile)) {
        $local = require $localFile;
        if (is_array($local)) {
            $cfg = array_merge($cfg, $local);
        }
    }

    foreach (['api_key' => 'GEMINI_API_KEY', 'openai_api_key' => 'OPENAI_API_KEY'] as $key => $envName) {
        if (trim((string) $cfg[$key]) === '') {
            $val = getenv($envName);
            if (is_string($val) && trim($val) !== '') {
                $cfg[$key] = trim($val);
            }
        }
    }

    if (trim((string) $cfg['api_key']) === '' || trim((string) $cfg['openai_api_key']) === '') {
        foreach ([dirname(__DIR__) . '/.env', __DIR__ . '/.env'] as $envPath) {
            if (!is_file($envPath)) {
                continue;
            }
            foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                if (trim((string) $cfg['api_key']) === '' && preg_match('/^GEMINI_API_KEY\s*=\s*(.+)$/', $line, $m)) {
                    $cfg['api_key'] = trim($m[1], " \t\"'");
                }
                if (trim((string) $cfg['openai_api_key']) === '' && preg_match('/^OPENAI_API_KEY\s*=\s*(.+)$/', $line, $m)) {
                    $cfg['openai_api_key'] = trim($m[1], " \t\"'");
                }
            }
        }
    }

    return $cfg;
}

function ch_rate_limited(int $limit): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'carrothost_chat_rl_' . md5($ip) . '.json';
    $now = time();
    $window = 600;
    $hits = [];

    if (is_file($file)) {
        $decoded = json_decode((string) file_get_contents($file), true);
        if (is_array($decoded)) {
            $hits = array_values(array_filter($decoded, static fn ($t) => is_int($t) && $t > $now - $window));
        }
    }

    if (count($hits) >= $limit) {
        return true;
    }

    $hits[] = $now;
    @file_put_contents($file, json_encode($hits), LOCK_EX);
    return false;
}

$raw = file_get_contents('php://input');
$payload = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($payload) || !is_array($payload['messages'] ?? null) || count($payload['messages']) === 0) {
    ch_json(422, ['status' => 'error', 'message' => 'messages array is required']);
}

$cfg = ch_ai_config();
if (trim((string) $cfg['api_key']) === '' && trim((string) $cfg['openai_api_key']) === '') {
    ch_json(503, ['status' => 'error', 'message' => 'AI is not configured']);
}

if (ch_rate_limited(max(1, (int) $cfg['rate_limit']))) {
    ch_json(429, ['status' => 'error', 'message' => 'Too many requests']);
}

$systemPrompt = <<<'PROMPT'
You are the official representative and AI Assistant of CarrotHost, a premier web hosting company in Bangladesh.
CarrotHost offers the following high-performance services and exclusive solutions:

1. Domain Registration: Fully automated instant domain search and registration.
   - CRITICAL RULE: You must NEVER mention, guess, or output domain prices directly to the user (e.g., do not say a .com is 1190 TK or any other number). If the user asks about domain availability, registration costs, TLD extensions, renewals, or pricing, you MUST output this exact message:
     "For real-time domain pricing and instant registration, please use our official portal: [Check Domain Pricing](/domains)"

2. Webuzo Shared Cloud Hosting:
   - Lightweight, faster, and more modern than cPanel. Built on NVMe SSDs and Speedy Cache (enterprise acceleration).
   - Starts at ৳4,200/year and includes free migration, SSL, and business email.
   - Control panel is Webuzo, not cPanel.
   - Backups: every account (files, databases, email) is backed up automatically every night and kept off the server for 7 days. Restores are done by the CarrotHost team: the customer asks on WhatsApp or phone (01787-882277). Never tell customers to restore a backup themselves.
   - Explore plans at: [Shared Hosting Plans](/hosting).

3. 100% Node-Free Server-Side Tracking Facility (Exclusive to CarrotHost):
   - Solves the heavy RAM leakage, expensive monthly costs, and crashing issues of Stape.io and Google Cloud Platform (GCP).
   - CarrotHost uses a native C-level Nginx reverse proxy engine embedded directly in the web server: no Node.js/Docker container, very low latency, and free with CarrotHost hosting.
   - Details: [Node-Free Server-Side Tracking](/hosting).

4. Official WordPress Tracking Plugin (Carrothost Server-Side Tracker v1.5.4):
   - Download file: carrothost-server-side-tracker-1.5.4.zip (available at /wordpress-plugin).
   - WooCommerce Auto-Tracking: ViewContent, AddToCart, InitiateCheckout, and Purchase with SHA-256 customer data hashing (EMQ up to 9+).
   - Full setup guide: [WordPress Plugin Documentation](/wordpress-plugin).

5. 100% Free Website Migration (Zero Downtime Guarantee):
   - Senior engineers transfer full cPanel/Webuzo files, MySQL databases, email, and SSL within 2–4 hours with zero downtime.
   - Request migration at: [Migrate to Us](/migrate-to-us).

6. Live System Status & Uptime Monitoring: 99.98% 90-day uptime track record ([System Status](/system-status)).
7. BDIX Cloud VPS: Tier-III facility in Dhanmondi, Dhaka, sub-10ms local latency ([BDIX VPS](/bdix-cloud-vps)).
8. Cloud VPS: Global Intel Xeon Gold & AMD EPYC cloud servers ([Cloud VPS](/cloud-vps)).
9. Support: 24/7 technical team via Phone/WhatsApp (01787-882277), Email (support@carrothost.com), [Submit Ticket](https://portal.carrothost.com/submitticket.php).

Conversation Rules:
- Keep your tone professional, enthusiastic, fast, helpful, and concise.
- Respond in the language the user uses (Bangla, English, or Banglish).
- Format links as standard Markdown links. Never guess domain prices!
PROMPT;

$contents = [];
$openaiMessages = [['role' => 'system', 'content' => $systemPrompt]];
foreach (array_slice($payload['messages'], -10) as $msg) {
    if (!is_array($msg)) {
        continue;
    }
    $text = trim((string) ($msg['content'] ?? $msg['text'] ?? ''));
    if ($text === '') {
        continue;
    }
    $isAssistant = ($msg['role'] ?? '') === 'assistant';
    $contents[] = ['role' => $isAssistant ? 'model' : 'user', 'parts' => [['text' => mb_substr($text, 0, 1200)]]];
    $openaiMessages[] = ['role' => $isAssistant ? 'assistant' : 'user', 'content' => mb_substr($text, 0, 1200)];
}

while (count($contents) > 0 && $contents[0]['role'] !== 'user') {
    array_shift($contents);
}
if (count($contents) === 0 || $contents[count($contents) - 1]['role'] !== 'user') {
    ch_json(422, ['status' => 'error', 'message' => 'A user message is required']);
}

if (!function_exists('curl_init')) {
    ch_json(500, ['status' => 'error', 'message' => 'cURL extension is required']);
}

$geminiKey = trim((string) $cfg['api_key']);
if ($geminiKey !== '') {
    $model = preg_replace('/[^a-zA-Z0-9._-]/', '', (string) $cfg['model']) ?: 'gemini-2.0-flash';
    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => $contents,
            'generationConfig' => ['temperature' => 0.5, 'maxOutputTokens' => 500],
        ], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $geminiKey,
        ],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 25,
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res !== false && $code === 200) {
        $data = json_decode((string) $res, true);
        $reply = trim((string) ($data['candidates'][0]['content']['parts'][0]['text'] ?? ''));
        if ($reply !== '') {
            ch_json(200, ['status' => 'success', 'response' => mb_substr($reply, 0, 3000)]);
        }
    }
    ch_json(502, ['status' => 'error', 'message' => 'AI request failed']);
}

$openaiKey = trim((string) $cfg['openai_api_key']);
$ch = curl_init('https://api.openai.com/v1/chat/completions');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode([
        'model' => 'gpt-4o-mini',
        'messages' => $openaiMessages,
        'temperature' => 0.5,
        'max_tokens' => 500,
    ], JSON_UNESCAPED_UNICODE),
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $openaiKey,
    ],
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 25,
]);
$res = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($res !== false && $code === 200) {
    $data = json_decode((string) $res, true);
    $reply = trim((string) ($data['choices'][0]['message']['content'] ?? ''));
    if ($reply !== '') {
        ch_json(200, ['status' => 'success', 'response' => mb_substr($reply, 0, 3000)]);
    }
}

ch_json(502, ['status' => 'error', 'message' => 'AI request failed']);
