<?php

declare(strict_types=1);

namespace BelkaTech\TraceMonitor\Service;

final class MessageSerializer
{
    /**
     * @param array $data
     * @return string
     * @throws \Exception
     */
    public function serialize(array $data): string
    {
        $serializedData = json_encode($data, JSON_INVALID_UTF8_IGNORE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($serializedData === false) {
            throw new \Exception('Error serialize data');
        }
        return $serializedData;
    }
}
