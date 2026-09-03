<?php

namespace App\Services\sub;

use Carbon\Carbon;

class IdexNotificationLogParser
{
    /**
     * @return array<int, array{msisdn:string, channelId:string, operatorId:string, requestId:string, status:string, price:float, time:Carbon}>
     */
    public function parseContent(string $content): array
    {
        $events = [];
        $entryPattern = '/\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] local\.DEBUG: input\s*\nArray\s*\n\((.*?)\n\)/s';
        preg_match_all($entryPattern, $content, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $fields = [];
            if (preg_match_all('/^\s*\[(\w+)\]\s*=>\s*(.*)$/m', $match[2], $fieldMatches, PREG_SET_ORDER)) {
                foreach ($fieldMatches as $fieldMatch) {
                    $fields[$fieldMatch[1]] = trim($fieldMatch[2]);
                }
            }

            if (empty($fields['MSISDN']) || empty($fields['Status']) || empty($fields['ChannelID'])) {
                continue;
            }

            $events[] = [
                'msisdn'     => $fields['MSISDN'],
                'channelId'  => $fields['ChannelID'],
                'operatorId' => $fields['OperatorID'] ?? '',
                'requestId'  => $fields['RequestID'] ?? '',
                'status'     => $fields['Status'],
                'price'      => (float) ($fields['Price'] ?? 0),
                'time'       => Carbon::parse($match[1]),
            ];
        }

        return $events;
    }

    /**
     * @param string[] $filePaths
     * @return array<int, array{msisdn:string, channelId:string, operatorId:string, requestId:string, status:string, price:float, time:Carbon}>
     */
    public function parseFiles(array $filePaths): array
    {
        $events = [];
        foreach ($filePaths as $path) {
            if (!is_readable($path)) {
                continue;
            }
            $events = array_merge($events, $this->parseContent(file_get_contents($path)));
        }

        return $events;
    }

    /**
     * @param array<int, array{msisdn:string, channelId:string, status:string, price:float, time:Carbon}> $events
     * @param string[] $statuses
     */
    public function latestEventTime(array $events, string $msisdn, array $statuses): ?Carbon
    {
        $latest = null;
        foreach ($events as $event) {
            if ($event['msisdn'] !== $msisdn || !in_array($event['status'], $statuses, true)) {
                continue;
            }
            if ($latest === null || $event['time']->greaterThan($latest)) {
                $latest = $event['time'];
            }
        }

        return $latest;
    }

    /**
     * @param array<int, array{msisdn:string, channelId:string, status:string, price:float, time:Carbon}> $events
     * @return array<string, float> channelId => median price
     */
    public function medianPriceByChannel(array $events, string $status = 'RSC-BL'): array
    {
        $pricesByChannel = [];
        foreach ($events as $event) {
            if ($event['status'] !== $status || $event['price'] <= 0) {
                continue;
            }
            $pricesByChannel[$event['channelId']][] = $event['price'];
        }

        $medians = [];
        foreach ($pricesByChannel as $channelId => $prices) {
            sort($prices);
            $count = count($prices);
            $mid = intdiv($count, 2);
            $medians[$channelId] = $count % 2 === 0
                ? ($prices[$mid - 1] + $prices[$mid]) / 2
                : $prices[$mid];
        }

        return $medians;
    }
}
