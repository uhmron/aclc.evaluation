<?php

declare(strict_types=1);

function arrayToXml($data, int $level = 0, string $rootName = 'data'): string
{
    $xml = '';
    $indent = str_repeat('  ', $level);
    
    if ($level === 0 && (!is_array($data) || !isset($data[0]))) {
        $xml .= "  <{$rootName}>\n";
    }
    
    foreach ($data as $key => $value) {
        if (is_numeric($key)) {
            $key = 'item';
        }
        
        $key = preg_replace('/[^a-zA-Z0-9_-]/', '_', $key);
        
        if (is_array($value)) {
            if (array_keys($value) !== range(0, count($value) - 1)) {
                $xml .= "{$indent}  <{$key}>\n";
                $xml .= arrayToXml($value, $level + 1);
                $xml .= "{$indent}  </{$key}>\n";
            } else {
                foreach ($value as $item) {
                    if (is_array($item)) {
                        $xml .= "{$indent}  <{$key}>\n";
                        $xml .= arrayToXml($item, $level + 1);
                        $xml .= "{$indent}  </{$key}>\n";
                    } else {
                        $xml .= "{$indent}  <{$key}>" . htmlspecialchars((string)$item) . "</{$key}>\n";
                    }
                }
            }
        } else {
            $xml .= "{$indent}  <{$key}>" . htmlspecialchars((string)$value) . "</{$key}>\n";
        }
    }
    
    if ($level === 0 && (!is_array($data) || !isset($data[0]))) {
        $xml .= "  </{$rootName}>\n";
    }
    
    return $xml;
}

function xmlToArray(string $xmlString): array
{
    $xmlString = preg_replace('/<\?xml.*?\?>/', '', $xmlString);
    $prev = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($xmlString);
    libxml_use_internal_errors($prev);
    
    if ($xml === false) {
        return [];
    }
    
    $json = json_encode($xml);
    $array = json_decode($json, true);
    
    if (is_array($array)) {
        foreach ($array as $key => $value) {
            if (is_array($value) && count($value) === 1 && isset($value[0])) {
                $array[$key] = $value[0];
            }
        }
    }
    
    return $array ?? [];
}