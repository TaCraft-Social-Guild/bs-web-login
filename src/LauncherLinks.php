<?php

namespace TcsLauncherLogin;

/// 首页下载按钮的列表配置。
class LauncherLinks
{
    public const LINKS_OPTION = 'tcs_launcher_links';

    // 旧版只填一个下载地址，保留兼容，避免老配置升级后按钮消失。
    private const OLD_URL_OPTION = 'tcs_launcher_download_url';

    /// 读取后台配置，整理成首页能直接用的按钮数组。
    public static function all(): array
    {
        $raw = trim((string) option(self::LINKS_OPTION, '', true));

        if ($raw === '') {
            $oldUrl = trim((string) option(self::OLD_URL_OPTION, '', true));
            if ($oldUrl === '') {
                return [];
            }

            $raw = trans('TcsLauncherLogin::general.launcher-notice-button').'|'.$oldUrl;
        }

        return self::parse($raw);
    }

    /// 把后台的多行文本转成按钮列表。每行格式为「名称|地址」。
    public static function parse(string $raw): array
    {
        $links = [];
        $unnamed = 0;

        foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            [$name, $url] = self::splitLine($line);
            $url = self::validUrl($url);
            if ($url === null) {
                continue;
            }

            $name = trim($name);
            if ($name === '') {
                $name = self::nameFromUrl($url, ++$unnamed);
            }

            $links[] = ['name' => $name, 'url' => $url];
        }

        return $links;
    }

    /// 拆开「名称|地址」。没写名称时，整行都当成地址。
    private static function splitLine(string $line): array
    {
        foreach (['|', "\t"] as $separator) {
            if (str_contains($line, $separator)) {
                $parts = explode($separator, $line, 2);

                return [$parts[0], trim($parts[1])];
            }
        }

        // 也接受「名称 = 地址」，但只在这一行明显是网址时才拆，避免误伤带参数的链接。
        if (preg_match('/^\s*([^:=\s][^:=|]*?)\s*=\s*(https?:\/\/.+)\s*$/i', $line, $matches)) {
            return [$matches[1], trim($matches[2])];
        }

        return ['', $line];
    }

    /// 只放行 http/https，避免后台误填 javascript: 之类的地址。
    private static function validUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return null;
        }

        return filter_var($url, FILTER_VALIDATE_URL) ?: null;
    }

    /// 只填地址时，用域名前缀给按钮起个默认名字。
    private static function nameFromUrl(string $url, int $index): string
    {
        $host = parse_url($url, PHP_URL_HOST) ?: '';
        $host = preg_replace('/^www\./i', '', $host) ?: '';
        $label = explode('.', $host)[0] ?? '';

        if ($label !== '') {
            return ucfirst($label);
        }

        return trans('TcsLauncherLogin::general.launcher-default-name', ['index' => $index]);
    }
}
