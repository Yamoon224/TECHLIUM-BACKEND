<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

/**
 * Finds the real brand of an inventory product from its name (first rule that matches wins).
 * Unrecognised products get the generic brand instead of a random first word like "Leather".
 */
final class InventoryBrandResolver
{
    public const GENERIC = 'Générique';

    /** @var list<array{0: string, 1: string}> brand => regex on the lowercase name */
    private const RULES = [
        ['Green Lion', '/^(green|grenn) ?(lion|utra)|^green utra/u'],
        ['Lacoste', '/^lacoste|^lacsote|\blacoste\b/u'],
        ['Karl Lagerfeld', '/karl lagerfeld/u'],
        ['Levelo', '/levelo/u'],
        ['Guess', '/^guess/u'],
        ['Kajsa', '/^kajsa/u'],
        ['Maccoy', '/maccoy/u'],
        ['WIWU', '/^wiwu/u'],
        ['Porodo', '/^porodo/u'],
        ['Belkin', '/^belkin/u'],
        ['King Kong', '/king ?kong/u'],
        ['Joy Room', '/joy room/u'],
        ['Urban Vitamin', '/urban vitamin/u'],
        ['Anker', '/anker/u'],
        ['Oraimo', '/^oraimo/u'],
        ['Varta', '/^varta/u'],
        ['Lexon', '/lexon/u'],
        ['Ray-Ban', '/^rayban|^ray-ban/u'],
        ['reMarkable', '/^remarkable/u'],
        ['Amazon', '/^amazon/u'],
        ['Whoop', '/^whoop/u'],
        ['Hollyland', '/^hollyland/u'],
        ['Oplink', '/^oplink/u'],
        ['Tectalk', '/^tectalk/u'],
        ['Epson', '/^epson/u'],
        ['Shokz', '/^shokz/u'],
        ['Beats', '/^powerbeats|^beats/u'],
        ['Marshall', '/^marshall/u'],
        ['Harman Kardon', '/^onyx studio/u'],
        ['Bose', '/^bose/u'],
        ['JBL', '/^jbl/u'],
        ['DJI', '/^dji/u'],
        ['Insta360', '/^insta ?360/u'],
        ['Fujifilm', '/^fujifilm/u'],
        ['HP', '/^hp /u'],
        ['Meta', '/^meta quest/u'],
        ['Lenovo', '/^lenovo/u'],
        ['Honor', '/^honor/u'],
        ['Xiaomi', '/^(redmi|xiaomi|mi wifi)/u'],
        ['Google', '/^google/u'],
        ['Nintendo', '/nintendo|antichoc switch2/u'],
        ['PlayStation', '/^ps5|^ps |^ps portal|^playstation|^dualsense|^sony|ps5|game traveler/u'],
        ['Samsung', '/^samsung|silicone magnet case|clear magnet case/u'],
        ['Apple', '/\bapple\b|^(iphone|ipad|macbook|airpods|airtag|magic |pencil|serie 11|cable lightning|cable usb-c iphone|magsafe charger|magnetic fast charger|iphone air)/u'],
    ];

    public static function resolve(string $name): string
    {
        $n = mb_strtolower($name);

        foreach (self::RULES as [$brand, $pattern]) {
            if (preg_match($pattern, $n) === 1) {
                return $brand;
            }
        }

        return self::GENERIC;
    }
}
