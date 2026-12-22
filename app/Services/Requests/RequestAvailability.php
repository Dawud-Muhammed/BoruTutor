<?php

declare(strict_types=1);

namespace App\Services\Requests;

use Illuminate\Support\Facades\Validator;
use stdClass;

final class RequestAvailability
{
    /** Only used after validation of the common fields. Alternative times never determine lesson counts.
     * @param  array<string,mixed>  $data
     */
    public static function error(array $data): ?string
    {
        $value = $data['availability'];
        $validator = Validator::make(['a' => $value], [
            'a' => 'required|array:flexible,times',
            'a.flexible' => 'required|boolean:strict',
            'a.times' => 'present|array|list|max:7',
            'a.times.*' => 'required|array:day,start,end',
            'a.times.*.day' => 'required|integer:strict|between:1,7',
            'a.times.*.start' => 'required|string|date_format:H:i',
            'a.times.*.end' => 'required|string|date_format:H:i',
        ]);
        if ($validator->fails()) {
            return 'rqInvalid';
        }

        $times = $value['times'];
        if ($value['flexible']) {
            return $times === [] && $data['days'] === range(1, 7)
                && $data['start'] === '00:00' && $data['end'] === '23:59' ? null : 'rqInvalid';
        }

        // One range per selected day, with the first range echoed in the original columns.
        if (array_column($times, 'day') !== $data['days']
            || $times[0]['start'] !== $data['start'] || $times[0]['end'] !== $data['end']) {
            return 'rqInvalid';
        }
        foreach ($times as $range) {
            if (RequestTerms::minutes($range['start']) + $data['duration'] > RequestTerms::minutes($range['end'])) {
                return 'rqInterval';
            }
        }

        return null;
    }

    /** @return array{flexible:bool,windows:list<array{day:int,start:string,end:string}>} */
    public static function summary(stdClass $row): array
    {
        if (isset($row->availability)) {
            $specific = json_decode($row->availability, true, flags: JSON_THROW_ON_ERROR);

            return ['flexible' => $specific['flexible'], 'windows' => $specific['times']];
        }
        $start = self::time($row->starts);
        $end = self::time($row->ends);
        $windows = [];
        foreach (json_decode($row->days, true, flags: JSON_THROW_ON_ERROR) as $day) {
            $windows[] = ['day' => $day, 'start' => $start, 'end' => $end];
        }

        return ['flexible' => false, 'windows' => $windows];
    }

    public static function time(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
