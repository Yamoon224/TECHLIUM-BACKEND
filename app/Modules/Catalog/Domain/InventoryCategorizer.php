<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain;

/**
 * Maps an inventory product name to one of the existing storefront categories using ordered
 * keyword rules (first match wins, so specific rules come before generic ones).
 */
final class InventoryCategorizer
{
    public const FALLBACK = 'Accessoires et énergie';

    /** @var list<array{0: string, 1: string}> category name => regex, tested on the lowercase name */
    private const RULES = [
        ['Jeux vidéo', '/^ps5 (?!(multi|cooling))|^cd nintendo|mario kart world|^playstation (?!pulse)|^nintendo switch|^meta quest|^ps portal|dualsense|sony playstation|^ps5? |joykon|antichoc switch2|game traveler|sac ps5|slicon case protector ps5|cooling/u'],
        ['Smartphones', '/^iphone \d|^samsung galaxy (a|s|z|fold|flip)\d|^redmi (a|note|\d)|^honor (x|\d|magic|play|t)|^xiaomi/u'],
        ['Tablettes', '/^ipad (\d|a16|air|pro)|^samsung galaxy tab|^redmi pad|^honor pad|^lenovo tab|^remarkable paper pro 11|^amazon fire/u'],
        ['Ordinateurs portables', '/^macbook|^hp elitebook|^lenovo thinkpad/u'],
        ['Imprimantes et scanners', '/^hp laser/u'],
        ['Télévisions', '/^samsung tele/u'],
        ['Écrans et moniteurs', '/^moniteur|^hp series 5|^epson/u'],
        ['Montres connectées', '/^(serie 11|apple i?watch|samsung galaxy watch|google fitbit|google watch|whoop|porodo trackfit|green lion watch \d+mm silver|green lion watch .*communica|green lion communicate|green lion \d+mm .*communicate|smart watch)/u'],
        ['Stockage', '/usb flash drive|^usb \d+giga/u'],
        ['Réseau et internet', '/^mi wifi|extender/u'],
        ['Sécurité et maison connectée', '/^airtag/u'],
        ['Photo et vidéo', '/^dji (?!mic)|^insta ?360|^fujifilm|gimbal|osmo/u'],
        ['Sono et DJ', '/^dji mic|^hollyland/u'],
        ['Enceintes Bluetooth', '/^jbl (flip|charge|boombox|extreme|clip|go|xtreme)|^marshall|^onyx studio|^bose s1|360 diffusion/u'],
        ['Casques et écouteurs', '/^jbl|^airpods|^apple airpods|^apple earpods|^powerbeats|shokz|pearl pods|true sireless|stéréo|^playstation pulse/u'],
        // Accessoires: protections, sacs, câbles, coques... tout le reste va dans la catégorie par défaut
        ['Accessoires et énergie', '/./u'],
    ];

    public static function categorize(string $name): string
    {
        $n = mb_strtolower($name);

        foreach (self::RULES as [$category, $pattern]) {
            if (preg_match($pattern, $n) === 1) {
                return $category;
            }
        }

        return self::FALLBACK;
    }
}
