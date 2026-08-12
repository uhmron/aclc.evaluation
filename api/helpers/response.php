<?php

declare(strict_types=1);

$GLOBALS['response_format'] = 'json';
$GLOBALS['pagination'] = null;

function set_response_format(string $format): void
{
    $GLOBALS['response_format'] = $format === 'xml' ? 'xml' : 'json';
}

function get_response_format(): string
{
    return $GLOBALS['response_format'];
}

function respond(int $statusCode, $data = null, string $message = ''): void
{
    http_response_code($statusCode);
    
    if (get_response_format() === 'json') {
        respondJson($statusCode, $data, $message);
    } else {
        respondXml($statusCode, $data, $message);
    }
}

function respondJson(int $statusCode, $data = null, string $message = ''): void
{
    header('Content-Type: application/json; charset=UTF-8');
    
    $response = [
        'success' => $statusCode >= 200 && $statusCode < 300,
        'status_code' => $statusCode,
    ];
    
    if (!empty($message)) {
        $response['message'] = $message;
    }
    
    if ($data !== null) {
        $response['data'] = $data;
    }
    
    if ($GLOBALS['pagination'] !== null) {
        $response['pagination'] = $GLOBALS['pagination'];
    }
    
    echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function respondXml(int $statusCode, $data = null, string $message = ''): void
{
    header('Content-Type: application/xml; charset=UTF-8');
    
    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
    $xml .= "<response>\n";
    $xml .= "  <success>" . (($statusCode >= 200 && $statusCode < 300) ? 'true' : 'false') . "</success>\n";
    $xml .= "  <status_code>{$statusCode}</status_code>\n";
    
    if (!empty($message)) {
        $xml .= "  <message>" . htmlspecialchars($message) . "</message>\n";
    }
    
    if ($data !== null) {
        if (is_array($data)) {
            $xml .= arrayToXml($data, 1);
        } else {
            $xml .= "  <data>" . htmlspecialchars((string)$data) . "</data>\n";
        }
    }
    
    if ($GLOBALS['pagination'] !== null) {
        $xml .= "  <pagination>\n";
        foreach ($GLOBALS['pagination'] as $key => $value) {
            $xml .= "    <{$key}>{$value}</{$key}>\n";
        }
        $xml .= "  </pagination>\n";
    }
    
    $xml .= "</response>";
    echo $xml;
    exit;
}

function setPagination(int $total, int $limit, int $offset): void
{
    $GLOBALS['pagination'] = [
        'total' => $total,
        'limit' => $limit,
        'offset' => $offset,
        'next_offset' => $offset + $limit,
        'has_more' => ($offset + $limit) < $total
    ];
}

// Convenience functions
function respondOk($data = null, string $message = 'Success'): void
{
    respond(200, $data, $message);
}

function respondCreated($data = null, string $message = 'Resource created'): void
{
    respond(201, $data, $message);
}

function respondNoContent(): void
{
    http_response_code(204);
    exit;
}

function respondBadRequest(string $message = 'Invalid request'): void
{
    respond(400, null, $message);
}

function respondUnauthorized(string $message = 'Authentication required'): void
{
    respond(401, null, $message);
}

function respondForbidden(string $message = 'Access denied'): void
{
    respond(403, null, $message);
}

function respondNotFound(string $message = 'Resource not found'): void
{
    respond(404, null, $message);
}

function respondConflict(string $message = 'Resource conflict'): void
{
    respond(409, null, $message);
}

function respondServerError(string $message = 'Internal server error'): void
{
    respond(500, null, $message);
}