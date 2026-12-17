<?php

namespace App\Support\Access;

/**
 * Every permission the admin panel knows about, and the starting permissions
 * of each built-in role. A permission is "module.action", e.g. bookings.edit.
 *
 * Area-scoped modules hold records that belong to one conservation area: a
 * user can only use them in the areas assigned to them (or every area when
 * the user has "All areas"). Global modules (rates, users, settings) are not
 * tied to an area.
 *
 * The database (roles, permissions, permission_role) is the live copy: a
 * Super Admin can change role permissions there. AccessControlSeeder adds
 * anything new from this file without overwriting such changes.
 */
final class Catalogue
{
    public const ACTIONS = [
        'view' => 'View',
        'create' => 'Create',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'approve' => 'Approve / confirm',
        'export' => 'Export',
    ];

    /** module => [label, area-scoped?, actions, help] */
    public const MODULES = [
        'areas' => ['Conservation area details', true, ['view', 'create', 'edit', 'delete'], 'Area information. Creating a new area is normally for Super Admins.'],
        'galleries' => ['Galleries and photos', true, ['view', 'create', 'edit', 'delete'], 'Cover photos and galleries. Photos of destinations that are not an area (Admin > Destination Photos, e.g. Community-Based Tourism) need "All areas".'],
        'accommodation' => ['Accommodation', true, ['view', 'create', 'edit', 'delete'], 'Accommodation types, capacity and prices.'],
        'units' => ['Rooms and units', true, ['view', 'create', 'edit', 'delete'], 'Individual rooms and their assignment to guests.'],
        'packages' => ['Packages', true, ['view', 'create', 'edit', 'delete'], 'Packages and experiences.'],
        'activities' => ['Activities', true, ['view', 'create', 'edit', 'delete'], 'Activities and attractions.'],
        'availability' => ['Availability and blocked dates', true, ['view', 'create', 'edit', 'delete'], 'Availability calendar and blocked dates.'],
        'bookings' => ['Bookings', true, ['view', 'create', 'edit', 'delete', 'approve', 'export'], 'Approve = change status (confirm, cancel, complete), assign staff and override availability.'],
        'payments' => ['Payments', true, ['view', 'edit', 'approve'], 'Payment status and payment records. Edit = record payments and refunds, and replace or remove a guest\'s receipt; Approve = confirm a payment after checking the receipt (records it and confirms the booking).'],
        'finance' => ['Financial information', true, ['view', 'export'], 'Booking value, collected payments, outstanding amounts and revenue figures.'],
        'reports' => ['Reports', true, ['view', 'export'], 'Operational reports and analytics.'],
        'quotations' => ['Quotations', true, ['view', 'create', 'edit', 'delete'], 'Quotations for customised tours.'],
        'enquiries' => ['Enquiries', false, ['view', 'edit', 'delete'], 'Enquiries sent from the website (travel plans, transport, collaborations). Edit = change status and add notes. Enquiries are not tied to an area.'],
        'grievances' => ['Grievances and complaints', true, ['view', 'edit', 'approve'], 'Complaints sent from the website. Edit = add internal remarks and move a complaint through review (Under review, In progress, Awaiting information). Approve = assign officers, set priority, resolve, close and reopen. Complaints with no conservation area need "All areas". Complaints cannot be deleted.'],
        'audit' => ['Audit log', true, ['view'], 'Users see entries for their own areas; entries not tied to an area need "All areas".'],
        'rates' => ['Visitor rates', false, ['view', 'edit', 'approve'], 'Rate cards are shared by all areas. Edit = draft cards and activating them; Approve = change prices on the active (live) card directly.'],
        'users' => ['Users and access', false, ['view', 'create', 'edit', 'delete'], 'User accounts, roles, area assignments and permissions.'],
        'settings' => ['System settings', false, ['view', 'edit'], 'System status, maintenance mode and backups.'],
        'analytics' => ['Website analytics', false, ['view', 'create', 'edit', 'delete', 'export'], 'Visitor statistics for registered websites (Admin > Websites). View and Export cover only the websites the user is assigned to. Edit = change the settings of websites where the user is a Website administrator. Create = register websites, and see and manage every website and who can see it (central administrator). Delete = archive and permanently delete websites (with Create).'],
        'changelog' => ['System changelog', false, ['view', 'edit'], 'Every change made to the system, from the code history and entered by hand. View = see the page and download it; Edit = add, edit, hide and delete entries.'],
    ];

    /** Built-in roles: key => [name, description, admin panel?] */
    public const ROLES = [
        'super_admin' => ['Super Administrator', 'Full access to everything, in every area.', true],
        'admin' => ['Administrator', 'Runs the operations of the areas assigned to them.', true],
        'staff' => ['Staff', 'Takes and manages bookings in the areas assigned to them.', true],
        'viewer' => ['Management / Viewer', 'Read-only access to the areas assigned to them.', true],
        'user' => ['Customer', 'Public website account. No admin panel access.', false],
    ];

    /** Starting permissions per role ('*' = every action of that module). */
    public const ROLE_DEFAULTS = [
        'super_admin' => '*', // has everything regardless (see AccessControl)
        'admin' => [
            'areas' => ['view', 'edit'], 'galleries' => '*', 'accommodation' => '*', 'units' => '*',
            'packages' => '*', 'activities' => '*', 'availability' => '*', 'bookings' => '*',
            'payments' => '*', 'finance' => '*', 'reports' => '*', 'quotations' => '*', 'audit' => '*',
            'rates' => ['view', 'edit'], // draft cards; changing the live card directly (approve) stays with Super Admins
            'settings' => ['view'], // system status page, read only
            'enquiries' => ['view', 'edit'],
            'grievances' => '*',
            'changelog' => ['view'],
            'analytics' => ['view', 'edit', 'export'], // only the websites assigned to them
        ],
        'staff' => [
            'areas' => ['view'], 'galleries' => ['view'], 'accommodation' => ['view'], 'units' => ['view'],
            'packages' => ['view'], 'activities' => ['view'], 'availability' => ['view'],
            'bookings' => ['view', 'create', 'edit'], 'quotations' => ['view'],
            'enquiries' => ['view', 'edit'],
            'grievances' => ['view', 'edit'],
        ],
        'viewer' => [
            'areas' => ['view'], 'galleries' => ['view'], 'accommodation' => ['view'], 'units' => ['view'],
            'packages' => ['view'], 'activities' => ['view'], 'availability' => ['view'],
            'bookings' => ['view'], 'quotations' => ['view'], 'reports' => ['view'],
            'enquiries' => ['view'],
            'grievances' => ['view'],
            'analytics' => ['view'], // only the websites assigned to them
        ],
        'user' => [],
    ];

    /** @return list<string> every "module.action" */
    public static function permissions(): array
    {
        $all = [];
        foreach (self::MODULES as $module => [, , $actions]) {
            foreach ($actions as $action) {
                $all[] = "{$module}.{$action}";
            }
        }

        return $all;
    }

    public static function exists(string $permission): bool
    {
        [$module, $action] = array_pad(explode('.', $permission, 2), 2, null);

        return isset(self::MODULES[$module]) && in_array($action, self::MODULES[$module][2], true);
    }

    public static function isScoped(string $permission): bool
    {
        return (bool) (self::MODULES[explode('.', $permission, 2)[0]][1] ?? false);
    }

    /** @return list<string> the default permissions of a built-in role */
    public static function defaultsFor(string $role): array
    {
        $defaults = self::ROLE_DEFAULTS[$role] ?? [];
        if ($defaults === '*') {
            return self::permissions();
        }

        $out = [];
        foreach ($defaults as $module => $actions) {
            foreach ($actions === '*' ? self::MODULES[$module][2] : $actions as $action) {
                $out[] = "{$module}.{$action}";
            }
        }

        return $out;
    }
}
