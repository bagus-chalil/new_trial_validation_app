<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * iERP `supply_type` = the kind of item (decision 2026-12-11). Only these five
 * are kept; any other value (4 = cosmetic primer / base, blank, ...) is ignored.
 */
final class IerpSupplyType
{
    public const FG = '1';

    public const WIP = '2';

    public const BULK = '3';

    public const RAW_MATERIAL = '6';

    public const PACKAGING_MATERIAL = '7';

    /** iERP status Z = "Tidak Berlanjut" (discontinued); N = "Selesai" (in use). */
    public const STATUS_DISCONTINUED = 'Z';

    /** supply_type => master tab key used by the Master Data page. */
    public const TABS = [
        self::FG => 'fg',
        self::WIP => 'wip',
        self::BULK => 'bulk',
        self::RAW_MATERIAL => 'rm',
        self::PACKAGING_MATERIAL => 'pm',
    ];

    public static function isKept(?string $supplyType): bool
    {
        return $supplyType !== null && isset(self::TABS[$supplyType]);
    }

    public static function tab(?string $supplyType): ?string
    {
        return $supplyType === null ? null : (self::TABS[$supplyType] ?? null);
    }

    /**
     * The supply type iERP gives $code when it is not $expected (so a code can
     * not be entered into the wrong master), or null when iERP agrees or does
     * not know the code.
     */
    public static function conflict(string $code, string $expected): ?string
    {
        if ($code === '' || ! Schema::hasTable('md_ierp_items')) {
            return null;
        }

        $type = DB::table('md_ierp_items')->where('item_code', $code)->value('supply_type');

        return $type === null || (string) $type === $expected ? null : (string) $type;
    }

    public static function forTab(string $tab): ?string
    {
        $type = array_search($tab, self::TABS, true);

        return $type === false ? null : (string) $type;
    }
}
