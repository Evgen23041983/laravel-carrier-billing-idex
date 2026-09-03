<?php

namespace App\Enums;

/**
 * Нормализованные статусы для session_click_ids.description_pin / description.
 *
 * IDEX отдаёт либо trxId (uuid или числовой id), либо errorCode/errors. errors —
 * это строка, в которой может лежать что угодно: символьный код (INVALID_REQUEST),
 * числовой код оператора (8001023), тот же код через пробел (OPERATOR NOT SUPPORTED)
 * или человеческое описание ("OTP has already expired."). Писать это в базу как есть
 * нельзя — колонка превращается в свалку. Здесь всё сводится к одному словарю.
 */
enum PinStatusEnum: string
{
    case SUBSCRIBED             = 'SUBSCRIBED';
    case SHAVED                 = 'SHAVED';
    case WRONG_PIN              = 'WRONG_PIN';
    case PIN_EXPIRED            = 'PIN_EXPIRED';
    case PIN_NOT_EXPIRED        = 'PIN_NOT_EXPIRED';
    case ATTEMPT_LIMIT          = 'ATTEMPT_LIMIT';
    case ALREADY_SUBSCRIBED     = 'ALREADY_SUBSCRIBED';
    case SUBSCRIBER_NOT_FOUND   = 'SUBSCRIBER_NOT_FOUND';
    case NO_BALANCE             = 'NO_BALANCE';
    case BALANCE_CHECK_ERROR    = 'BALANCE_CHECK_ERROR';
    case FRAUD_DETECTED         = 'FRAUD_DETECTED';
    case INVALID_REQUEST        = 'INVALID_REQUEST';
    case CHANNEL_NOT_FOUND      = 'CHANNEL_NOT_FOUND';
    case OPERATOR_NOT_SUPPORTED = 'OPERATOR_NOT_SUPPORTED';
    case AUTH_FAILED            = 'AUTH_FAILED';
    case RATE_LIMIT             = 'RATE_LIMIT';
    case TIMEOUT                = 'TIMEOUT';
    case SERVICE_CONFIG_ERROR   = 'SERVICE_CONFIG_ERROR';
    case PROVIDER_ERROR         = 'PROVIDER_ERROR';
    case NETWORK_ERROR          = 'NETWORK_ERROR';
    case UNKNOWN                = 'UNKNOWN';

    /**
     * Коды IDEX в нормализованном виде (разделители → пробел).
     * Ищем их и целиком, и как отдельное слово внутри текста ошибки.
     */
    private const KNOWN_CODES = [
        'OTP ATTEMPT LIMIT REACHED',
        'CURRENT OTP NOT EXPIRED',
        'OPERATOR NOT SUPPORTED',
        'CHANNEL NOT FOUND',
        'INVALID REQUEST',
        'FRAUD DETECTED',
        'REQUEST FAILED',
        'REQUEST ERROR',
        '8001001',
        '8001004',
        '8001006',
        '8001007',
        '8001009',
        '8001017',
        '8001022',
        '8001023',
        '8001099',
        '5200000',
        '5201004',
        '5201008',
        '5202036',
        '5202037',
    ];

    /**
     * Приводит ответ IDEX (errors / errorCode / текст исключения) к статусу словаря.
     */
    public static function fromError(mixed $error): self
    {
        $text = self::normalize(self::stringify($error));

        if ($text === '') {
            return self::UNKNOWN;
        }

        if ($status = self::fromCode($text)) {
            return $status;
        }

        // Код может быть завёрнут в предложение: "Subscribe failed: 8001023".
        foreach (self::KNOWN_CODES as $code) {
            if (preg_match('/\b' . preg_quote($code, '/') . '\b/', $text)) {
                return self::fromCode($code);
            }
        }

        // Кода нет вовсе — IDEX прислал только описание ошибки текстом.
        foreach (self::phraseMap() as $phrase => $status) {
            if (str_contains($text, $phrase)) {
                return $status;
            }
        }

        return self::UNKNOWN;
    }

    /**
     * Точное совпадение с кодом IDEX. null — код неизвестен.
     */
    private static function fromCode(string $code): ?self
    {
        return match ($code) {
            'CURRENT OTP NOT EXPIRED'   => self::PIN_NOT_EXPIRED,
            'OTP ATTEMPT LIMIT REACHED' => self::ATTEMPT_LIMIT,
            'INVALID REQUEST'           => self::INVALID_REQUEST,
            'CHANNEL NOT FOUND'         => self::CHANNEL_NOT_FOUND,
            'OPERATOR NOT SUPPORTED'    => self::OPERATOR_NOT_SUPPORTED,
            'FRAUD DETECTED'            => self::FRAUD_DETECTED,
            'REQUEST ERROR',                    // something went wrong
            'REQUEST FAILED',                   // оператор ответил, но не тем, что ждали
            '8001099',                          // general server error
            '8001004',                          // API communication issues
            '5200000'  => self::PROVIDER_ERROR, // general system error
            // 8001022 у IDEX — «OTP не совпал ИЛИ пользователь уже подписан».
            // В PIN-флоу подавляющее большинство — неверный PIN, отдельный
            // «уже подписан» приходит кодом 5201004.
            '8001022'  => self::WRONG_PIN,
            '8001023'  => self::PIN_EXPIRED,
            '8001006',                          // invalid access / не удалось аутентифицироваться
            '8001007'  => self::AUTH_FAILED,    // authorization failed
            '8001009'  => self::RATE_LIMIT,
            '8001017'  => self::TIMEOUT,
            '8001001'  => self::SERVICE_CONFIG_ERROR,
            '5201008'  => self::SUBSCRIBER_NOT_FOUND,
            '5201004'  => self::ALREADY_SUBSCRIBED,
            '5202036'  => self::BALANCE_CHECK_ERROR,
            '5202037'  => self::NO_BALANCE,
            default    => null,
        };
    }

    /**
     * Куски описаний из документации IDEX — на случай, когда в errors приходит
     * текст без кода. Порядок важен, срабатывает первое совпадение.
     *
     * @return array<string, self>
     */
    private static function phraseMap(): array
    {
        return [
            'FRAUD'                     => self::FRAUD_DETECTED,
            // «does not match ... Or customer already subscribed» — проверяем
            // до ALREADY SUBSCRIBED, иначе 8001022 уедет в чужой статус.
            'VERIFY ATTEMPT FAILED'     => self::WRONG_PIN,
            'DOES NOT MATCH'            => self::WRONG_PIN,
            'WRONG OTP WAS ENTERED'     => self::ATTEMPT_LIMIT,
            'ATTEMPT LIMIT'             => self::ATTEMPT_LIMIT,
            'NOT EXPIRED'               => self::PIN_NOT_EXPIRED,
            'EXPIRED'                   => self::PIN_EXPIRED,
            'ALREADY SUBSCRIBED'        => self::ALREADY_SUBSCRIBED,
            'SUBSCRIBER NOT FOUND'      => self::SUBSCRIBER_NOT_FOUND,
            'INSUFFICIENT'              => self::NO_BALANCE,
            'CHECKING CUSTOMER BALANCE' => self::BALANCE_CHECK_ERROR,
            'INVALID ACCESS'            => self::AUTH_FAILED,
            'AUTHORIZATION FAILED'      => self::AUTH_FAILED,
            'UNABLE TO AUTHENTICATE'    => self::AUTH_FAILED,
            'EXCEEDED THE ALLOWED'      => self::RATE_LIMIT,
            'RESPONSE TIMEOUT'          => self::TIMEOUT,
            'MISSING OR WRONG SERVICE'  => self::SERVICE_CONFIG_ERROR,
            'MISSING PARAMETERS'        => self::INVALID_REQUEST,
            'INVALID CHANNEL'           => self::CHANNEL_NOT_FOUND,
            'NOT SUPPORTED'             => self::OPERATOR_NOT_SUPPORTED,
            'GENERAL SERVER ERROR'      => self::PROVIDER_ERROR,
            'GENERAL SYSTEM ERROR'      => self::PROVIDER_ERROR,
            'SOMETHING WENT WRONG'      => self::PROVIDER_ERROR,
            'API COMMUNICATION'         => self::PROVIDER_ERROR,
            'DID NOT RETURN'            => self::PROVIDER_ERROR,
        ];
    }

    /**
     * Схлопывает регистр и любые разделители, чтобы OPERATOR_NOT_SUPPORTED,
     * "OPERATOR NOT SUPPORTED" и "operator not supported" стали одним значением.
     */
    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/[^A-Z0-9]+/', ' ', strtoupper($text)));
    }

    /**
     * errors может прийти строкой, числом или массивом — сводим к строке.
     */
    private static function stringify(mixed $error): string
    {
        if (is_array($error)) {
            return implode(' ', array_map(static fn ($item) => self::stringify($item), $error));
        }

        if (is_scalar($error)) {
            return (string) $error;
        }

        return '';
    }
}