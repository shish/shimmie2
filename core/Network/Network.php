<?php

declare(strict_types=1);

namespace Shimmie2;

final class Network
{
    public static function is_trusted_proxy(): bool
    {
        $ra = $_SERVER['REMOTE_ADDR'] ?? "0.0.0.0";
        if ($ra === "unix:") {
            return true;
        }

        $ra = IPAddress::parse($ra);
        foreach (SysConfig::getTrustedProxies() as $proxy) {
            if (IPRange::parse($proxy)->contains($ra)) {
                return true;
            }
        }
        return false;
    }

    public static function is_bot(): bool
    {
        /** @var string $ua */
        $ua = $_SERVER["HTTP_USER_AGENT"] ?? "No UA";
        return (
            str_contains($ua, "Googlebot")
            || str_contains($ua, "YandexBot")
            || str_contains($ua, "bingbot")
            || str_contains($ua, "msnbot")
            || str_contains($ua, "PetalBot")
        );
    }

    /**
     * Get real IP if behind a reverse proxy
     */
    public static function get_real_ip(): IPAddress
    {
        $ip = $_SERVER['REMOTE_ADDR'];

        if ($ip === "unix:") {
            $ip = "0.0.0.0";
        }

        if (Network::is_trusted_proxy()) {
            if (isset($_SERVER['HTTP_X_REAL_IP'])) {
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    $ip = $_SERVER['HTTP_X_REAL_IP'];
                }
            }

            if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
                $last_ip = $ips[count($ips) - 1];
                if (filter_var($last_ip, FILTER_VALIDATE_IP)) {
                    $ip = $last_ip;
                }
            }
        }

        return IPAddress::parse($ip);
    }

    /**
     * Get the currently active IP, masked to make it not change when the last
     * octet or two change, for use in session cookies and such
     */
    public static function get_session_ip(): IPAddress
    {
        $mask = Ctx::$config->get(UserAccountsConfig::SESSION_HASH_MASK);
        $addr = (string)Network::get_real_ip();
        try {
            $addr = \Safe\inet_ntop(\Safe\inet_pton($addr) & \Safe\inet_pton($mask));
        } catch (\Safe\Exceptions\NetworkException $e) {
            throw new ServerError("Failed to mask IP address ($addr/$mask)");
        }
        return IPAddress::parse($addr);
    }

    /**
     * @return array<IPAddress>
     */
    public static function resolve_hostname(string $host): array
    {
        $ips = [];
        // \Safe\dns_get_record is broken due to implicit `nameservers=null`
        $records = @\dns_get_record($host, DNS_A + DNS_AAAA);
        if ($records !== false) {
            foreach ($records as $record) {
                if (isset($record['ip'])) {
                    $ips[] = IPAddressV4::parse($record['ip']);
                } elseif (isset($record['ipv6'])) {
                    $ips[] = IPAddressV6::parse($record['ipv6']);
                }
            }
        }

        // Fallback for environments where dns_get_record() is unavailable/fails
        if (empty($ips)) {
            $a = @\gethostbynamel($host);
            if ($a !== false) {
                foreach ($a as $ip) {
                    $ips[] = IPAddressV4::parse($ip);
                }
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * Make sure a user isn't attempting to fetch file://...,
     * http://localhost, http://192.168.0.1, etc.
     *
     * @return IPAddress The first resolved IP address
     */
    private static function validate_url_for_fetch(string $url): IPAddress
    {
        $parsed = parse_url($url);
        if (!$parsed || !isset($parsed['scheme']) || !isset($parsed['host'])) {
            throw new InvalidInput("Invalid URL: cannot parse");
        }

        $scheme = $parsed['scheme'];
        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new InvalidInput("Invalid URL: '$scheme' is not allowed");
        }

        $host = $parsed['host'];
        $ips = self::resolve_hostname($host);
        if (empty($ips)) {
            throw new InvalidInput("Invalid URL: cannot resolve hostname '$host'");
        }
        foreach ($ips as $ip) {
            if ($ip->is_private() || $ip->is_localhost()) {
                throw new InvalidInput("Invalid URL: connects to a private IP address");
            }
        }
        return $ips[0];
    }

    /**
     * @param non-empty-string $url
     * @return header-array
     */
    public static function fetch_url(string $url, Path $mfile): array
    {
        if (Ctx::$config->get(UploadConfig::TRANSLOAD_ENGINE) === "none") {
            throw new InvalidInput("No transload engine configured");
        }
        $resolved_ip = (string)self::validate_url_for_fetch($url);

        if (Ctx::$config->get(UploadConfig::TRANSLOAD_ENGINE) === "curl" && function_exists("curl_init")) {
            $parsed = parse_url($url);
            assert($parsed && isset($parsed['host']) && isset($parsed['scheme']));
            $host = $parsed['host'];
            $port = $parsed['port'] ?? ($parsed['scheme'] === 'https' ? 443 : 80);

            $ch = curl_init($url);
            assert($ch !== false);
            $fp = \Safe\fopen($mfile->str(), "w");

            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            # curl_setopt($ch, CURLOPT_VERBOSE, true);
            curl_setopt($ch, CURLOPT_HEADER, true);
            curl_setopt($ch, CURLOPT_REFERER, $url);
            curl_setopt($ch, CURLOPT_USERAGENT, "Shimmie-".SysConfig::getVersion());
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_RESOLVE, ["$host:$port:$resolved_ip"]);

            $response = curl_exec($ch);
            if ($response === false) {
                throw new ServerError("cURL failed: ".curl_error($ch));
            }
            if ($response === true) { // we use CURLOPT_RETURNTRANSFER, so this should never happen
                throw new ServerError("cURL failed successfully??");
            }

            $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $header_text = trim(substr($response, 0, $header_size));
            $headers = Network::http_parse_headers(implode("\n", \Safe\preg_split('/\R/', $header_text)));
            $body = substr($response, $header_size);

            fwrite($fp, $body);
            fclose($fp);
        }
        // Disabled pending security review
        /*
        elseif (Ctx::$config->get(UploadConfig::TRANSLOAD_ENGINE) === "wget") {
            $s_url = escapeshellarg($url);
            $s_mfile = escapeshellarg($mfile->str());
            system("wget --no-check-certificate $s_url --output-document=$s_mfile");
            if (!$mfile->exists()) {
                throw new ServerError("wget failed");
            }
            $headers = [];
        }
        */
        // Disabled pending security review
        /*
        elseif (Ctx::$config->get(UploadConfig::TRANSLOAD_ENGINE) === "fopen") {
            $fp_in = @fopen($url, "r");
            $fp_out = fopen($mfile->str(), "w");
            if (!$fp_in || !$fp_out) {
                throw new ServerError("fopen failed");
            }
            $length = 0;
            while (!feof($fp_in) && $length <= Ctx::$config->get(UploadConfig::SIZE)) {
                $data = \Safe\fread($fp_in, 8192);
                $length += strlen($data);
                fwrite($fp_out, $data);
            }
            fclose($fp_in);
            fclose($fp_out);

            $headers = Network::http_parse_headers(implode("\n", http_get_last_response_headers() ?? []));
        }
        */ else {
            throw new InvalidInput("No transload engine configured");
        }

        if ($mfile->filesize() === 0) {
            @$mfile->unlink();
            throw new InvalidInput("No data found in $url -- perhaps the site has hotlink protection?");
        }

        return $headers;
    }

    /**
     * @return header-array
     */
    public static function http_parse_headers(string $raw_headers): array
    {
        $headers = [];

        foreach (explode("\n", $raw_headers) as $h) {
            $h = explode(':', $h, 2);

            if (isset($h[1])) {
                if (!isset($headers[$h[0]])) {
                    $headers[$h[0]] = trim($h[1]);
                } elseif (is_array($headers[$h[0]])) {
                    $tmp = array_merge($headers[$h[0]], [trim($h[1])]);
                    $headers[$h[0]] = $tmp;
                } else {
                    $tmp = array_merge([$headers[$h[0]]], [trim($h[1])]);
                    $headers[$h[0]] = $tmp;
                }
            }
        }
        return $headers;
    }

    /**
     * HTTP Headers can sometimes be lowercase which will cause issues.
     * In cases like these, we need to make sure to check for them if the camelcase version does not exist.
     *
     * @param header-array $headers
     * @return string|array<string>|null
     */
    public static function find_header(array $headers, string $name): mixed
    {
        $header = null;

        if (array_key_exists($name, $headers)) {
            $header = $headers[$name];
        } else {
            $headers = array_change_key_case($headers); // convert all to lower case.
            $lc_name = strtolower($name);

            if (array_key_exists($lc_name, $headers)) {
                $header = $headers[$lc_name];
            }
        }

        return $header;
    }
}
