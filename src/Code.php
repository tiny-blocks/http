<?php

declare(strict_types=1);

namespace TinyBlocks\Http;

/**
 * HTTP response status codes indicate whether a specific HTTP request has been successfully completed.
 * Responses are grouped in five classes:
 *
 * Informational (100 to 199)
 * Successful (200 to 299)
 * Redirection (300 to 399)
 * Client error (400 to 499)
 * Server error (500 to 599)
 *
 * The <code>is*()</code> instance helpers validate by enum case, so they cover only the status codes
 * represented here. Status codes outside this list (for example 250) return false for every instance
 * helper. The static <code>isSuccessCode()</code> and <code>isErrorCode()</code> check the numeric range
 * instead, so 250 is a success code and 520 an error code.
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Status#information_responses
 */
enum Code: int
{
    private const int LAST_ERROR = 599;

    private const int LAST_SUCCESS = 299;

    private const array REASON_PHRASES = [
        100 => 'Continue',
        101 => 'Switching Protocols',
        102 => 'Processing',
        103 => 'Early Hints',
        200 => 'OK',
        201 => 'Created',
        202 => 'Accepted',
        203 => 'Non-Authoritative Information',
        204 => 'No Content',
        205 => 'Reset Content',
        206 => 'Partial Content',
        207 => 'Multi-Status',
        208 => 'Already Reported',
        226 => 'IM Used',
        300 => 'Multiple Choices',
        301 => 'Moved Permanently',
        302 => 'Found',
        303 => 'See Other',
        304 => 'Not Modified',
        307 => 'Temporary Redirect',
        308 => 'Permanent Redirect',
        400 => 'Bad Request',
        401 => 'Unauthorized',
        402 => 'Payment Required',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        407 => 'Proxy Authentication Required',
        408 => 'Request Timeout',
        409 => 'Conflict',
        410 => 'Gone',
        411 => 'Length Required',
        412 => 'Precondition Failed',
        413 => 'Content Too Large',
        414 => 'URI Too Long',
        415 => 'Unsupported Media Type',
        416 => 'Range Not Satisfiable',
        417 => 'Expectation Failed',
        418 => "I'm a teapot",
        421 => 'Misdirected Request',
        422 => 'Unprocessable Content',
        423 => 'Locked',
        424 => 'Failed Dependency',
        425 => 'Too Early',
        426 => 'Upgrade Required',
        428 => 'Precondition Required',
        429 => 'Too Many Requests',
        431 => 'Request Header Fields Too Large',
        451 => 'Unavailable For Legal Reasons',
        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
        504 => 'Gateway Timeout',
        505 => 'HTTP Version Not Supported',
        506 => 'Variant Also Negotiates',
        507 => 'Insufficient Storage',
        508 => 'Loop Detected',
        510 => 'Not Extended',
        511 => 'Network Authentication Required'
    ];

    # Informational 1xx
    case CONTINUE = 100;
    case SWITCHING_PROTOCOLS = 101;
    case PROCESSING = 102;
    case EARLY_HINTS = 103;

    # Successful 2xx
    case OK = 200;
    case CREATED = 201;
    case ACCEPTED = 202;
    case NON_AUTHORITATIVE_INFORMATION = 203;
    case NO_CONTENT = 204;
    case RESET_CONTENT = 205;
    case PARTIAL_CONTENT = 206;
    case MULTI_STATUS = 207;
    case ALREADY_REPORTED = 208;
    case IM_USED = 226;

    # Redirection 3xx
    case MULTIPLE_CHOICES = 300;
    case MOVED_PERMANENTLY = 301;
    case FOUND = 302;
    case SEE_OTHER = 303;
    case NOT_MODIFIED = 304;
    case TEMPORARY_REDIRECT = 307;
    case PERMANENT_REDIRECT = 308;

    # Client error 4xx
    case BAD_REQUEST = 400;
    case UNAUTHORIZED = 401;
    case PAYMENT_REQUIRED = 402;
    case FORBIDDEN = 403;
    case NOT_FOUND = 404;
    case METHOD_NOT_ALLOWED = 405;
    case NOT_ACCEPTABLE = 406;
    case PROXY_AUTHENTICATION_REQUIRED = 407;
    case REQUEST_TIMEOUT = 408;
    case CONFLICT = 409;
    case GONE = 410;
    case LENGTH_REQUIRED = 411;
    case PRECONDITION_FAILED = 412;
    case PAYLOAD_TOO_LARGE = 413;
    case URI_TOO_LONG = 414;
    case UNSUPPORTED_MEDIA_TYPE = 415;
    case RANGE_NOT_SATISFIABLE = 416;
    case EXPECTATION_FAILED = 417;
    case IM_A_TEAPOT = 418;
    case MISDIRECTED_REQUEST = 421;
    case UNPROCESSABLE_ENTITY = 422;
    case LOCKED = 423;
    case FAILED_DEPENDENCY = 424;
    case TOO_EARLY = 425;
    case UPGRADE_REQUIRED = 426;
    case PRECONDITION_REQUIRED = 428;
    case TOO_MANY_REQUESTS = 429;
    case REQUEST_HEADER_FIELDS_TOO_LARGE = 431;
    case UNAVAILABLE_FOR_LEGAL_REASONS = 451;

    # Server error 5xx
    case INTERNAL_SERVER_ERROR = 500;
    case NOT_IMPLEMENTED = 501;
    case BAD_GATEWAY = 502;
    case SERVICE_UNAVAILABLE = 503;
    case GATEWAY_TIMEOUT = 504;
    case HTTP_VERSION_NOT_SUPPORTED = 505;
    case VARIANT_ALSO_NEGOTIATES = 506;
    case INSUFFICIENT_STORAGE = 507;
    case LOOP_DETECTED = 508;
    case NOT_EXTENDED = 510;
    case NETWORK_AUTHENTICATION_REQUIRED = 511;

    /**
     * Tells whether the given code falls in the error range, 400 to 599, named by the enum or not.
     *
     * @param int $code The HTTP status code to check.
     * @return bool True when the code falls in the error range, otherwise false.
     */
    public static function isErrorCode(int $code): bool
    {
        return $code >= Code::BAD_REQUEST->value && $code <= Code::LAST_ERROR;
    }

    /**
     * Tells whether the given code is a valid HTTP status code represented by the enum.
     *
     * @param int $code The HTTP status code to check.
     * @return bool True when the code exists in the enum, otherwise false.
     */
    public static function isValidCode(int $code): bool
    {
        return !is_null(Code::tryFrom($code));
    }

    /**
     * Tells whether the given code falls in the success range, 200 to 299, named by the enum or not.
     *
     * @param int $code The HTTP status code to check.
     * @return bool True when the code falls in the success range, otherwise false.
     */
    public static function isSuccessCode(int $code): bool
    {
        return $code >= Code::OK->value && $code <= Code::LAST_SUCCESS;
    }

    /**
     * Resolves a Code from a nullable status code.
     *
     * @param int|null $code The HTTP status code to resolve, or null when absent.
     * @return Code|null The matching Code, or null when the input is null or not represented.
     */
    public static function tryFromNullable(?int $code): ?Code
    {
        if (is_null($code)) {
            return null;
        }

        return Code::tryFrom($code);
    }

    /**
     * Tells whether the status code falls in the 4xx or 5xx range.
     *
     * Equivalent to <code>isClientError() || isServerError()</code>.
     *
     * @return bool True when the code represents an error response.
     */
    public function isError(): bool
    {
        return Code::isErrorCode(code: $this->value);
    }

    /**
     * Returns the reason phrase of the status, without its code.
     *
     * <p>The phrases are the ones of the IANA registry, which leaves 418 without one. A phrase can differ from the
     * name of the case: 413 is <code>Content Too Large</code> and 422 is <code>Unprocessable Content</code>.</p>
     *
     * @return string The reason phrase, such as <code>Not Found</code>.
     * @see https://www.iana.org/assignments/http-status-codes
     */
    public function message(): string
    {
        return Code::REASON_PHRASES[$this->value];
    }

    /**
     * Tells whether the status code falls in the 2xx range.
     *
     * @return bool True when the code represents a successful response.
     */
    public function isSuccess(): bool
    {
        return Code::isSuccessCode(code: $this->value);
    }

    /**
     * Tells whether the status code represents a request or gateway timeout.
     *
     * @return bool True when the code is 408 Request Timeout or 504 Gateway Timeout.
     */
    public function isTimeout(): bool
    {
        return match ($this) {
            Code::REQUEST_TIMEOUT,
            Code::GATEWAY_TIMEOUT => true,
            default               => false
        };
    }

    /**
     * Tells whether the status code falls in the 4xx range.
     *
     * @return bool True when the code represents a client error response.
     */
    public function isClientError(): bool
    {
        return $this->value >= Code::BAD_REQUEST->value && $this->value <= Code::UNAVAILABLE_FOR_LEGAL_REASONS->value;
    }

    /**
     * Tells whether the status code falls in the 3xx range.
     *
     * @return bool True when the code represents a redirection response.
     */
    public function isRedirection(): bool
    {
        return $this->value >= Code::MULTIPLE_CHOICES->value && $this->value <= Code::PERMANENT_REDIRECT->value;
    }

    /**
     * Tells whether the status code falls in the 5xx range.
     *
     * @return bool True when the code represents a server error response.
     */
    public function isServerError(): bool
    {
        return $this->value >= Code::INTERNAL_SERVER_ERROR->value
            && $this->value <= Code::NETWORK_AUTHENTICATION_REQUIRED->value;
    }

    /**
     * Tells whether the status code falls in the 1xx range.
     *
     * @return bool True when the code represents an informational response.
     */
    public function isInformational(): bool
    {
        return $this->value >= Code::CONTINUE->value && $this->value <= Code::EARLY_HINTS->value;
    }
}
