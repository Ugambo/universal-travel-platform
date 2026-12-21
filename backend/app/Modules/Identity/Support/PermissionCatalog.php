<?php

namespace App\Modules\Identity\Support;

/**
 * The single source of truth for permissions and default roles.
 * `php artisan permissions:sync` writes this catalogue to the database.
 */
final class PermissionCatalog
{
    /** @return array<string, array{scope:string, group:string, description:string}> */
    public static function permissions(): array
    {
        $agency = [
            'dashboard.view' => ['dashboard', 'View the agency dashboard'],
            'bookings.view' => ['bookings', 'View bookings'],
            'bookings.create' => ['bookings', 'Create bookings'],
            'bookings.update' => ['bookings', 'Update bookings'],
            'bookings.confirm' => ['bookings', 'Confirm bookings'],
            'bookings.cancel' => ['bookings', 'Cancel bookings'],
            'quotations.manage' => ['bookings', 'Create and send quotations'],
            'visa.manage' => ['bookings', 'Review and process visa applications'],
            'payments.view' => ['finance', 'View payments'],
            'payments.record' => ['finance', 'Record and request payments'],
            'refunds.process' => ['finance', 'Process refunds'],
            'invoices.manage' => ['finance', 'Manage invoices and receipts'],
            'customers.view' => ['customers', 'View customers'],
            'customers.manage' => ['customers', 'Create, update and delete customers'],
            'customers.view_sensitive' => ['customers', 'View passport and identity documents'],
            'packages.manage' => ['catalogue', 'Manage tour packages and categories'],
            'destinations.manage' => ['catalogue', 'Manage destinations'],
            'services.manage' => ['catalogue', 'Manage flights, hotels, visa and insurance services'],
            'content.manage' => ['website', 'Manage website content and pages'],
            'appearance.manage' => ['website', 'Manage branding and appearance'],
            'staff.view' => ['team', 'View staff'],
            'staff.manage' => ['team', 'Invite, update and remove staff'],
            'roles.manage' => ['team', 'Manage roles and permissions'],
            'settings.manage' => ['settings', 'Manage agency settings, domains and services'],
            'payment_gateways.manage' => ['settings', 'Manage payment gateway credentials'],
            'integrations.manage' => ['settings', 'Manage integrations'],
            'subscription.manage' => ['settings', 'Manage the agency subscription'],
            'notifications.manage' => ['settings', 'Manage notification templates'],
            'support.request' => ['settings', 'Open and follow support requests with the platform'],
            'reports.view' => ['reports', 'View reports'],
            'audit.view' => ['reports', 'View the audit log'],
        ];

        $platform = [
            'platform.dashboard.view' => ['platform', 'View the platform overview'],
            'platform.agencies.view' => ['agencies', 'View agencies'],
            'platform.agencies.manage' => ['agencies', 'Register, verify, suspend and edit agencies'],
            'platform.agencies.impersonate' => ['agencies', 'Act inside an agency for support'],
            'platform.plans.manage' => ['subscriptions', 'Manage subscription plans'],
            'platform.subscriptions.manage' => ['subscriptions', 'Manage agency subscriptions'],
            'platform.users.manage' => ['platform', 'Manage platform administrators'],
            'platform.settings.manage' => ['platform', 'Manage platform settings'],
            'platform.audit.view' => ['platform', 'View platform audit logs'],
            'platform.support.manage' => ['platform', 'Answer agency support requests'],
            'platform.notifications.manage' => ['platform', 'Publish system notifications to agencies'],
            'platform.system.view' => ['platform', 'View system status (health, queue, scheduler, backups)'],
        ];

        $out = [];
        foreach ($agency as $key => [$group, $description]) {
            $out[$key] = ['scope' => 'agency', 'group' => $group, 'description' => $description];
        }
        foreach ($platform as $key => [$group, $description]) {
            $out[$key] = ['scope' => 'platform', 'group' => $group, 'description' => $description];
        }

        return $out;
    }

    /** @return list<string> */
    public static function keys(string $scope): array
    {
        return array_keys(array_filter(self::permissions(), fn ($p) => $p['scope'] === $scope));
    }

    /** @return array<string, array{name:string, scope:string, description:string, permissions:list<string>}> */
    public static function systemRoles(): array
    {
        $agencyAll = self::keys('agency');
        $platformAll = self::keys('platform');

        return [
            'platform_super_admin' => [
                'name' => 'Platform Super Admin', 'scope' => 'platform',
                'description' => 'Full control of the platform.',
                'permissions' => $platformAll,
            ],
            'platform_support' => [
                'name' => 'Platform Support Administrator', 'scope' => 'platform',
                'description' => 'Read access to agencies and support tooling.',
                'permissions' => ['platform.dashboard.view', 'platform.agencies.view', 'platform.agencies.impersonate', 'platform.audit.view', 'platform.support.manage', 'platform.system.view'],
            ],
            'agency_owner' => [
                'name' => 'Agency Owner', 'scope' => 'agency',
                'description' => 'Owns the agency account. Full agency access.',
                'permissions' => $agencyAll,
            ],
            'agency_admin' => [
                'name' => 'Agency Administrator', 'scope' => 'agency',
                'description' => 'Full agency access except subscription management.',
                'permissions' => array_values(array_diff($agencyAll, ['subscription.manage'])),
            ],
            'travel_manager' => [
                'name' => 'Travel Manager', 'scope' => 'agency',
                'description' => 'Manages products, bookings and customers.',
                'permissions' => ['dashboard.view', 'bookings.view', 'bookings.create', 'bookings.update', 'bookings.confirm', 'bookings.cancel', 'quotations.manage', 'visa.manage', 'customers.view', 'customers.manage', 'customers.view_sensitive', 'packages.manage', 'destinations.manage', 'services.manage', 'payments.view', 'reports.view', 'staff.view', 'support.request'],
            ],
            'booking_officer' => [
                'name' => 'Booking Officer', 'scope' => 'agency',
                'description' => 'Handles enquiries, quotations and bookings.',
                'permissions' => ['dashboard.view', 'bookings.view', 'bookings.create', 'bookings.update', 'quotations.manage', 'visa.manage', 'customers.view', 'customers.manage', 'customers.view_sensitive', 'payments.view'],
            ],
            'finance_officer' => [
                'name' => 'Finance Officer', 'scope' => 'agency',
                'description' => 'Handles payments, invoices and refunds.',
                'permissions' => ['dashboard.view', 'bookings.view', 'payments.view', 'payments.record', 'refunds.process', 'invoices.manage', 'customers.view', 'reports.view'],
            ],
            'support_officer' => [
                'name' => 'Customer Support Officer', 'scope' => 'agency',
                'description' => 'Assists customers with enquiries.',
                'permissions' => ['dashboard.view', 'bookings.view', 'customers.view', 'customers.manage'],
            ],
            'content_manager' => [
                'name' => 'Content Manager', 'scope' => 'agency',
                'description' => 'Manages the public website.',
                'permissions' => ['dashboard.view', 'content.manage', 'appearance.manage', 'packages.manage', 'destinations.manage'],
            ],
        ];
    }
}
