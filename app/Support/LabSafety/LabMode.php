<?php

declare(strict_types=1);

namespace App\Support\LabSafety;

/**
 * Fail-closed lab detection. Any single lab signal turns lab mode on.
 */
final class LabMode
{
    private static ?bool $override = null;

    /** @var list<string> */
    private static array $reasons = [];

    public static function isActive(): bool
    {
        if (self::$override !== null) {
            return self::$override;
        }

        return self::reasons() !== [];
    }

    /**
     * @return list<string>
     */
    public static function reasons(): array
    {
        $reasons = [];

        if ((bool) config('seo-ops-lab.force', false)) {
            $reasons[] = 'SEO_OPS_LAB_MODE';
        }

        $folder = basename(str_replace('\\', '/', rtrim(base_path(), '/\\')));
        foreach ((array) config('seo-ops-lab.lab_folder_patterns', []) as $pattern) {
            if (is_string($pattern) && @preg_match($pattern, $folder) === 1) {
                $reasons[] = 'lab_folder:'.$folder;
                break;
            }
        }

        $dbPattern = (string) config('seo-ops-lab.lab_database_pattern', '/_lab_/i');
        foreach (['mysql', 'omi_seo_ai', 'omi_seeding', 'omi_social_automation', (string) config('database.default')] as $name) {
            $database = config("database.connections.{$name}.database");
            if (is_string($database) && $database !== '' && @preg_match($dbPattern, basename($database)) === 1) {
                $reasons[] = 'lab_database:'.$name;
                break;
            }
        }

        self::$reasons = $reasons;

        return $reasons;
    }

    /**
     * Self-registration stays as configured outside lab mode; in lab mode it is off unless
     * seo-ops-lab.self_registration is explicitly true.
     */
    public static function allowsSelfRegistration(): bool
    {
        return ! self::isActive() || (bool) config('seo-ops-lab.self_registration', false);
    }

    /**
     * Test seam only.
     */
    public static function override(?bool $active): void
    {
        self::$override = $active;
    }
}
