<?php
/**
 * wp-create-draft.php
 *
 * Создаёт черновик (status = draft) на WordPress-сайте через REST API.
 *
 * Использование:
 *   php wp-create-draft.php <site_url> <username> <password> [title] [content]
 *
 * Пример:
 *   php wp-create-draft.php https://example.com admin "xxxx xxxx xxxx xxxx xxxx xxxx" "Заголовок" "Текст поста"
 *
 * ВАЖНО про пароль:
 *   WordPress REST API не принимает обычный пароль от аккаунта для Basic Auth —
 *   он это блокирует по умолчанию. Нужен "Application Password"
 *   (Пользователи -> Профиль -> Application Passwords, доступно начиная с WP 5.6).
 *   Именно такой пароль (в формате "xxxx xxxx xxxx xxxx xxxx xxxx") нужно передавать
 *   третьим аргументом. Обычный логин-пароль вернёт 401.
 */

// ═══════════════════════════════════════════════════════════════════════════════
//  SECTION 1: CONFIGURATION & CONSTANTS
// ═══════════════════════════════════════════════════════════════════════════════

const CONNECT_TIMEOUT = 10;   // секунд на установление соединения
const REQUEST_TIMEOUT = 15;   // секунд на весь запрос целиком
const MAX_REDIRECTS = 3;    // максимум редиректов

// ═══════════════════════════════════════════════════════════════════════════════
//  SECTION 2: UTILITY FUNCTIONS
// ═══════════════════════════════════════════════════════════════════════════════

/**
 * Выводит сообщение об ошибке в stderr и завершает скрипт с ненулевым кодом.
 *
 * @param string $message Основное сообщение об ошибке
 * @param int $exitCode Код выхода (по умолчанию 1)
 * @param array $details Дополнительные детали для вывода
 */
function fail(string $message, int $exitCode = 1, array $details = []): never
{
    fwrite(STDERR, "Ошибка: {$message}");
    foreach ($details as $label => $value) {
        if ($value !== null && $value !== '') {
            fwrite(STDERR, "{$label}: {$value}");
        }
    }
    exit($exitCode);
}

/**
 * Парсит аргументы командной строки.
 *
 * Функция принимает ТОЛЬКО пользовательские аргументы (без $argv[0] — имени скрипта).
 * Это делает функцию чистой: она не зависит от глобальной структуры $argv.
 *
 * @param string $scriptName Имя скрипта (для вывода подсказки)
 * @param array $args Массив пользовательских аргументов ($argv без $argv[0])
 * @return array{siteUrl: string, username: string, password: string, title: string, content: string}
 */
function parseArguments(string $scriptName, array $args): array
{
    $siteUrl = $args[0] ?? null;
    $username = $args[1] ?? null;
    $password = $args[2] ?? null;
    $title = $args[3] ?? ('Тестовый черновик ' . date('Y-m-d H:i:s'));
    $content = $args[4] ?? 'Это тестовый текст поста, созданный через REST API.';

    if (!$siteUrl || !$username || !$password) {
        $usage = "Использование: php {$scriptName} <site_url> <username> <password> [title] [content]";
        fail("Не хватает обязательных параметров.", 1, ['Подсказка' => $usage]);
    }

    return [
        'siteUrl' => rtrim($siteUrl, '/'),
        'username' => $username,
        'password' => implode(' ', array_slice($args, 2)), // пароль может содержать пробелы
        'title' => $title,
        'content' => $content,
    ];
}

/**
 * Формирует JSON-пейлоад для создания черновика.
 *
 * @param string $title Заголовок поста
 * @param string $content Текст поста
 * @return string JSON-строка
 */
function buildPayload(string $title, string $content): string
{
    $payload = json_encode([
        'title' => $title,
        'content' => $content,
        'status' => 'draft',
    ], JSON_UNESCAPED_UNICODE);

    if ($payload === false) {
        fail("Не удалось сформировать JSON для запроса", 1, [
            'Причина' => json_last_error_msg()
        ]);
    }

    return $payload;
}

/**
 * Выполняет HTTP POST-запрос через cURL.
 *
 * @param string $url URL эндпоинта
 * @param string $payload JSON-тело запроса
 * @param string $username Логин пользователя
 * @param string $password Пароль (Application Password)
 * @return array{response: string|false, httpCode: int, curlErrno: int, curlError: string}
 */
function sendRequest(string $url, string $payload, string $username, string $password): array
{
    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_USERPWD => $username . ':' . $password,
        CURLOPT_CONNECTTIMEOUT => CONNECT_TIMEOUT,
        CURLOPT_TIMEOUT => REQUEST_TIMEOUT,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => MAX_REDIRECTS,
    ]);

    $response = curl_exec($ch);
    $curlErrno = curl_errno($ch);
    $curlError = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    return [
        'response' => $response,
        'httpCode' => $httpCode,
        'curlErrno' => $curlErrno,
        'curlError' => $curlError,
    ];
}

/**
 * Обрабатывает сетевые ошибки cURL.
 *
 * @param int $errno Номер ошибки cURL
 * @param string $error Текст ошибки cURL
 * @return never
 */
function handleNetworkError(int $errno, string $error): never
{
    $message = match ($errno) {
        CURLE_OPERATION_TIMEDOUT => 'Превышено время ожидания ответа от сайта (таймаут).',
        CURLE_COULDNT_RESOLVE_HOST => 'Не удалось определить адрес сайта — проверьте правильность URL.',
        CURLE_COULDNT_CONNECT => 'Не удалось подключиться к сайту (сайт недоступен / отклонил соединение).',
        CURLE_SSL_CONNECT_ERROR => 'Ошибка SSL-соединения при подключении к сайту.',
        default => 'Сетевая ошибка при обращении к сайту.',
    };

    fail($message, 1, [
        'Код ошибки cURL' => $errno,
        'Подробности' => $error,
    ]);
}

/**
 * Формирует понятное описание HTTP-ошибки.
 *
 * @param int $httpCode HTTP-код ответа
 * @return string
 */
function resolveHttpError(int $httpCode): string
{
    return match (true) {
        $httpCode === 401 => 'Неверный логин или пароль (401 Unauthorized). Убедитесь, что используется Application Password, а не обычный пароль от аккаунта.',
        $httpCode === 403 => 'Доступ запрещён: у пользователя недостаточно прав, либо REST API отключён/заблокирован (403 Forbidden).',
        $httpCode === 404 => 'Эндпоинт не найден (404). Проверьте адрес сайта и включён ли WordPress REST API (/wp-json/).',
        $httpCode >= 500 => "Ошибка на стороне сервера сайта (HTTP {$httpCode}).",
        default => 'Не удалось создать черновик — сервер вернул неожиданный ответ.',
    };
}

/**
 * Обрабатывает ошибки API WordPress.
 *
 * @param int $httpCode HTTP-код ответа
 * @param array|null $data Распарсенный JSON-ответ
 * @param string|false|null $raw Сырой ответ сервера
 * @return never
 */
function handleApiError(int $httpCode, ?array $data, string|false|null $raw = null): never
{
    $wpCode = $data['code'] ?? null;
    $wpMessage = $data['message'] ?? null;

    $reason = resolveHttpError($httpCode);

    $details = ['HTTP-код' => $httpCode];

    if ($wpCode !== null) {
        $details['Код ошибки WP'] = $wpCode;
    }
    if ($wpMessage !== null) {
        $details['Сообщение WP'] = $wpMessage;
    }
    if ($raw !== null && $raw !== false && $raw !== '' && $wpCode === null) {
        $details['Ответ сервера'] = $raw;
    }

    fail($reason, 1, $details);
}

/**
 * Обрабатывает успешный ответ от API.
 *
 * @param array $data Распарсенный JSON-ответ
 * @param string $siteUrl URL сайта
 * @return never
 */
function handleSuccess(array $data, string $siteUrl): never
{
    $postId = $data['id'];
    echo "Черновик успешно создан. ID поста: {$postId}";
    echo "Ссылка на редактирование: {$siteUrl}/wp-admin/post.php?post={$postId}&action=edit";
    exit(0);
}

// ═══════════════════════════════════════════════════════════════════════════════
//  SECTION 3: MAIN EXECUTION
// ═══════════════════════════════════════════════════════════════════════════════

// 1. Парсим аргументы — ПЕРЕДАЁМ ТОЛЬКО ПОЛЬЗОВАТЕЛЬСКИЕ АРГУМЕНТЫ (без $argv[0])
$args = parseArguments($argv[0], array_slice($argv, 1));

// 2. Формируем пейлоад
$payload = buildPayload($args['title'], $args['content']);

// 3. Отправляем запрос
$endpoint = $args['siteUrl'] . '/wp-json/wp/v2/posts';
$result = sendRequest($endpoint, $payload, $args['username'], $args['password']);

// 4. Обрабатываем сетевые ошибки
if ($result['curlErrno'] !== 0) {
    handleNetworkError($result['curlErrno'], $result['curlError']);
}

// 5. Парсим ответ
$data = json_decode($result['response'], true);

// 6. Успех: WordPress при создании поста возвращает 201 Created + объект с "id"
if ($result['httpCode'] === 201 && is_array($data) && isset($data['id'])) {
    handleSuccess($data, $args['siteUrl']);
}

// 7. Ошибки API
handleApiError($result['httpCode'], $data, $result['response']);
