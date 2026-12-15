<?php

/**
 * Weather forecast for the home page: where the browser says the user is, else the city of their 支店.
 * Source: MET Norway Locationforecast (free, CC BY 4.0: keep the credit on the page).
 * Only coordinates rounded to 0.1 degrees (about 10 km) leave this server, nothing about the user;
 * the position is not stored with the user. Answers are cached and shared by everyone.
 * MET Norway asks for a contact in the User-Agent: define WEATHER_USER_AGENT to set one.
 */
class Weather extends ApplicationModel {

    const URL = 'https://api.met.no/weatherapi/locationforecast/2.0/complete';
    const DAYS = 5;
    /** Late in the evening the hourly list runs on into tomorrow to keep this many hours. */
    const MIN_HOURS = 6;
    const MIN_CACHE = 1800;
    const RETRY_AFTER = 300;
    const MAX_STALE = 43200;
    /** Degrees around a known city that share its name and cache. */
    const SAME_CITY = 0.2;

    /** keyword in the branch name or address => city */
    const CITIES = array(
        '名古屋' => array('key' => 'nagoya', 'name' => '名古屋', 'lat' => '35.17', 'lon' => '136.91', 'timezone' => 'Asia/Tokyo'),
        '横浜' => array('key' => 'yokohama', 'name' => '横浜', 'lat' => '35.44', 'lon' => '139.64', 'timezone' => 'Asia/Tokyo'),
        'CAILY' => array('key' => 'hochiminh', 'name' => 'ホーチミン', 'lat' => '10.78', 'lon' => '106.70', 'timezone' => 'Asia/Ho_Chi_Minh'),
    );

    function __construct() {
        $this->table = DB_PREFIX . 'branches';
        $this->schema = array();
        $this->connect();
    }

    /** POST timezone, and lat, lon when the user agreed to share the position. */
    function forecast() {
        $city = $this->position() ?? $this->branchCity();
        // The request below can take seconds: do not block the user's other requests meanwhile.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $forecast = $this->load($city);
        if ($forecast === null) {
            return array('http_status' => 503, 'status' => 'error', 'error' => 'Weather service unavailable');
        }
        return $this->summarize($forecast, $city);
    }

    private function position() {
        $lat = filter_var($_POST['lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lon = filter_var($_POST['lon'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lon === false || abs($lat) > 90 || abs($lon) > 180) {
            return null;
        }
        foreach (self::CITIES as $city) {
            if (abs($lat - $city['lat']) <= self::SAME_CITY && abs($lon - $city['lon']) <= self::SAME_CITY) {
                return $city;
            }
        }
        $lat = sprintf('%.1F', $lat);
        $lon = sprintf('%.1F', $lon);
        return array(
            'key' => 'at_' . $lat . '_' . $lon,
            'name' => '現在地',
            'lat' => $lat,
            'lon' => $lon,
            'timezone' => $this->browserTimezone() ?? 'Asia/Tokyo',
        );
    }

    /** Browsers may send the old names (Asia/Saigon), so those count too. */
    private function browserTimezone() {
        $timezone = $_POST['timezone'] ?? null;
        return is_string($timezone) && in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? $timezone
            : null;
    }

    private function branchCity() {
        $branch = $this->fetchOne(sprintf(
            "SELECT b.name, b.address1, b.address2 FROM %1\$sbranches b JOIN %1\$suser u ON u.branch_id = b.id WHERE u.userid = '%2\$s'",
            DB_PREFIX,
            $this->quote((string)($_SESSION['userid'] ?? ''))
        ));
        $text = implode(' ', $branch);
        foreach (self::CITIES as $keyword => $city) {
            if (mb_strpos($text, $keyword) !== false) {
                return $city;
            }
        }
        // No 支店, or one in another city: a browser on Vietnam time or a guest (CAILY staff) is in Vietnam,
        // everybody else gets the head office.
        $inVietnam = in_array($this->browserTimezone(), array('Asia/Ho_Chi_Minh', 'Asia/Saigon'), true)
            || (string)($_SESSION['group'] ?? '') === '7';
        return self::CITIES[$inVietnam ? 'CAILY' : '名古屋'];
    }

    /** Cached source data; an old copy is better than nothing while the service is down. */
    private function load(array $city) {
        $dir = dirname(__DIR__) . '/cache/weather/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $file = $dir . $city['key'] . '.json';
        $cache = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
        if (!is_array($cache)) {
            $cache = array('expires' => 0, 'fetched' => 0, 'series' => null);
        }
        $now = time();
        if ($cache['expires'] <= $now) {
            $fresh = $this->download($city);
            if ($fresh !== null) {
                $cache = array('expires' => max($fresh['expires'], $now + self::MIN_CACHE), 'fetched' => $now, 'series' => $fresh['series']);
            } else {
                $cache['expires'] = $now + self::RETRY_AFTER;
            }
            @file_put_contents($file, json_encode($cache), LOCK_EX);
            $this->removeOldFiles($dir);
        }
        return is_array($cache['series']) && $now - $cache['fetched'] <= self::MAX_STALE ? $cache['series'] : null;
    }

    /** Positions nobody asks for any more. */
    private function removeOldFiles($dir) {
        foreach (glob($dir . 'at_*.json') ?: array() as $file) {
            if (filemtime($file) < time() - 2 * self::MAX_STALE) {
                @unlink($file);
            }
        }
    }

    private function download(array $city) {
        $expires = 0;
        $curl = curl_init(self::URL . '?lat=' . $city['lat'] . '&lon=' . $city['lon']);
        curl_setopt_array($curl, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => defined('WEATHER_USER_AGENT') ? WEATHER_USER_AGENT : 'groupware-dashboard/1.0',
            // Windows PHP ships without CA certificates: use the system's
            CURLOPT_SSL_OPTIONS => defined('CURLSSLOPT_NATIVE_CA') ? CURLSSLOPT_NATIVE_CA : 0,
            CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$expires) {
                if (stripos($line, 'expires:') === 0) {
                    $expires = intval(strtotime(trim(substr($line, 8))));
                }
                return strlen($line);
            },
        ));
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        $data = ($status === 200 || $status === 203) ? json_decode((string)$body, true) : null;
        $series = $data['properties']['timeseries'] ?? null;
        if (!is_array($series) || empty($series)) {
            error_log('Weather: ' . $city['key'] . ' HTTP ' . $status . ' ' . $error);
            return null;
        }
        return array('expires' => $expires, 'series' => $series);
    }

    /** Current conditions and one line per local day. */
    private function summarize(array $series, array $city) {
        $timezone = new DateTimeZone($city['timezone']);
        $now = new DateTime('now', $timezone);
        $today = $now->format('Y-m-d');
        $current = null;
        $days = array();
        $hours = array();
        $thisHour = $now->format('Y-m-d H');
        foreach ($series as $entry) {
            $time = (new DateTime($entry['time']))->setTimezone($timezone);
            $data = $entry['data'];
            if ($current === null || $time <= $now) {
                $current = $data;
            }
            $date = $time->format('Y-m-d');
            if (isset($data['next_1_hours']) && $time->format('Y-m-d H') >= $thisHour
                && ($date === $today || count($hours) < self::MIN_HOURS)) {
                $hours[] = array(
                    'time' => $time->format('Y-m-d H:i'),
                    'symbol' => $this->symbolName($data['next_1_hours']['summary']['symbol_code'] ?? ''),
                    'temperature' => intval(round($data['instant']['details']['air_temperature'])),
                    'rain' => round($data['next_1_hours']['details']['precipitation_amount'] ?? 0, 1),
                );
            }
            // The source starts at the current hour, so today's low and high cover the rest of the day.
            if ($date < $today) {
                continue;
            }
            if (!isset($days[$date])) {
                if (count($days) === self::DAYS) {
                    break;
                }
                $days[$date] = array('date' => $date, 'temperatures' => array(), 'rain' => 0.0, 'symbol' => '', 'distance' => 99);
            }
            $day = &$days[$date];
            $day['temperatures'][] = $data['instant']['details']['air_temperature'];
            $six = $data['next_6_hours'] ?? null;
            if (isset($data['next_1_hours'])) {
                $day['rain'] += $data['next_1_hours']['details']['precipitation_amount'] ?? 0;
            } elseif ($six !== null) {
                $day['rain'] += $six['details']['precipitation_amount'] ?? 0;
                foreach (array('air_temperature_min', 'air_temperature_max') as $key) {
                    if (isset($six['details'][$key])) {
                        $day['temperatures'][] = $six['details'][$key];
                    }
                }
            }
            // The six hours from about 10:00 stand for the day.
            $distance = abs(intval($time->format('G')) - 10);
            if ($six !== null && $distance < $day['distance']) {
                $day['symbol'] = $six['summary']['symbol_code'];
                $day['distance'] = $distance;
            }
            unset($day);
        }
        $rows = array();
        foreach ($days as $day) {
            $rows[] = array(
                'date' => $day['date'],
                'symbol' => $this->symbolName($day['symbol']),
                'min' => intval(round(min($day['temperatures']))),
                'max' => intval(round(max($day['temperatures']))),
                'rain' => round($day['rain'], 1),
            );
        }
        $details = $current['instant']['details'];
        $next = $current['next_1_hours'] ?? $current['next_6_hours'] ?? array();
        return array(
            'city' => $city['name'],
            'today' => $today,
            'current' => array(
                'symbol' => $this->symbolName($next['summary']['symbol_code'] ?? ''),
                'temperature' => intval(round($details['air_temperature'])),
                'humidity' => intval(round($details['relative_humidity'] ?? 0)),
                'wind' => round($details['wind_speed'] ?? 0, 1),
            ),
            'hours' => $hours,
            'days' => $rows,
        );
    }

    /** "lightrainshowers_day" → one of the few kinds the page draws. */
    private function symbolName($code) {
        $code = (string)$code;
        $night = substr($code, -6) === '_night' ? '_night' : '';
        foreach (array('thunder', 'snow', 'sleet', 'heavyrain', 'rain', 'fog') as $kind) {
            if (strpos($code, $kind) !== false) {
                return $kind;
            }
        }
        foreach (array('partlycloudy', 'cloudy', 'fair', 'clearsky') as $kind) {
            if (strpos($code, $kind) === 0) {
                return $kind === 'cloudy' ? $kind : $kind . $night;
            }
        }
        return 'cloudy';
    }
}
