<?php

namespace App\Enums;

enum RoleSlug: string
{
    case SuperAdmin = 'super_admin';
    case Owner = 'owner';
    case Manager = 'manager';
    case ServiceAdvisor = 'service_advisor';
    case Mechanic = 'mechanic';
    case Warehouse = 'warehouse';
    case Cashier = 'cashier';
    case Customer = 'customer';
    case FleetManager = 'fleet_manager';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin Platform',
            self::Owner => 'Owner Bengkel',
            self::Manager => 'Manager Bengkel',
            self::ServiceAdvisor => 'Service Advisor',
            self::Mechanic => 'Mekanik',
            self::Warehouse => 'Petugas Gudang',
            self::Cashier => 'Kasir',
            self::Customer => 'Pelanggan',
            self::FleetManager => 'Fleet Manager',
        };
    }

    public function isPlatformRole(): bool
    {
        return $this === self::SuperAdmin;
    }

    /**
     * @return list<self>
     */
    public static function tenantRoles(): array
    {
        return [
            self::Owner,
            self::Manager,
            self::ServiceAdvisor,
            self::Mechanic,
            self::Warehouse,
            self::Cashier,
            self::Customer,
            self::FleetManager,
        ];
    }
}
