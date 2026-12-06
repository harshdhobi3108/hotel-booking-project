
<?php

/**
 * =========================================================
 * HOTEL LUX - AI ASSIST PERMISSION MANAGER
 * =========================================================
 *
 * Central RBAC integration for HotelLux AI.
 * Requires admin/includes/auth_check.php first.
 */

final class PermissionManager
{
    private $role;
    private $staffId;

    private $permissions = [

        'admin' => [
            'view_dashboard',
            'view_rooms',
            'view_availability',
            'view_bookings',
            'view_calendar',
            'view_customers',
            'view_maintenance',
            'create_maintenance',
            'manage_maintenance',
            'update_maintenance',
            'view_expenses',
            'manage_expenses',
            'delete_expenses',
            'view_revenue',
            'manage_staff'
        ],

        'manager' => [
            'view_dashboard',
            'view_rooms',
            'view_availability',
            'view_bookings',
            'view_calendar',
            'view_customers',
            'view_maintenance',
            'create_maintenance',
            'manage_maintenance',
            'update_maintenance',
            'view_expenses',
            'manage_expenses',
            'delete_expenses',
            'view_revenue'
        ],

        'receptionist' => [
            'view_dashboard',
            'view_availability',
            'view_bookings',
            'view_calendar',
            'view_customers',
            'view_maintenance',
            'create_maintenance'
        ],

        'housekeeping' => [
            'view_dashboard',
            'view_availability',
            'view_maintenance',
            'update_maintenance'
        ],

        'accountant' => [
            'view_dashboard',
            'view_expenses',
            'manage_expenses',
            'view_revenue'
        ]
    ];

    private $permissionMap = [

        'view_dashboard'     => 'dashboard',
        'view_rooms'         => 'rooms',
        'view_availability'  => 'availability',
        'view_bookings'      => 'bookings',
        'view_calendar'      => 'calendar',
        'view_customers'     => 'customers',

        'view_maintenance'   => 'maintenance',
        'create_maintenance' => 'maintenance_create',
        'manage_maintenance' => 'maintenance_manage',
        'update_maintenance' => 'maintenance_update',

        'view_expenses'      => 'expenses',
        'manage_expenses'    => 'expenses_manage',
        'delete_expenses'    => 'expenses_delete',

        'view_revenue'       => 'revenue',
        'manage_staff'       => 'staff'
    ];

    public function __construct()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            throw new RuntimeException(
                'AI PermissionManager requires an active session.'
            );
        }

        if (
            empty($_SESSION['admin_id']) ||
            empty($_SESSION['admin_email'])
        ) {
            throw new RuntimeException(
                'Staff authentication is required.'
            );
        }

        if (!function_exists('hotelLuxCanAccess')) {
            throw new RuntimeException(
                'Central HotelLux RBAC system is not loaded.'
            );
        }

        $this->role = $_SESSION['admin_role'] ?? '';
        $this->staffId = (int) $_SESSION['admin_id'];

        if ($this->staffId <= 0) {
            throw new RuntimeException('Invalid staff ID.');
        }

        if (!isset($this->permissions[$this->role])) {
            throw new RuntimeException('Invalid staff role.');
        }

        if (!hotelLuxCanAccess('ai_assist')) {
            throw new RuntimeException(
                'You do not have permission to use AI Assist.'
            );
        }
    }

    public function getRole()
    {
        return $this->role;
    }

    public function getStaffId()
    {
        return $this->staffId;
    }

    public function can($capability)
    {
        if (
            !isset($this->permissions[$this->role]) ||
            !in_array(
                $capability,
                $this->permissions[$this->role],
                true
            )
        ) {
            return false;
        }

        if (!isset($this->permissionMap[$capability])) {
            return false;
        }

        return hotelLuxCanAccess(
            $this->permissionMap[$capability]
        );
    }

    public function requireCapability($capability)
    {
        if (!$this->can($capability)) {
            throw new RuntimeException(
                'Unauthorized AI data access: ' . $capability
            );
        }

        return true;
    }

    public function canViewFinancialData()
    {
        return (
            $this->can('view_revenue') ||
            $this->can('view_expenses')
        );
    }

    public function canViewCustomerDetails()
    {
        return $this->can('view_customers');
    }

    public function canViewBookingDetails()
    {
        return $this->can('view_bookings');
    }

    public function getMaintenanceScope()
    {
        if (!$this->can('view_maintenance')) {
            return 'none';
        }

        if (
            $this->role === 'housekeeping' &&
            !$this->can('manage_maintenance')
        ) {
            return 'assigned_only';
        }

        return 'all';
    }

    public function getAccessScope()
    {
        return [

            'staff_id' => $this->staffId,
            'role' => $this->role,

            'dashboard' => $this->can('view_dashboard'),
            'rooms' => $this->can('view_rooms'),
            'availability' => $this->can('view_availability'),
            'bookings' => $this->can('view_bookings'),
            'calendar' => $this->can('view_calendar'),
            'customers' => $this->can('view_customers'),

            'maintenance' => $this->getMaintenanceScope(),

            'maintenance_create' => $this->can('create_maintenance'),
            'maintenance_manage' => $this->can('manage_maintenance'),
            'maintenance_update' => $this->can('update_maintenance'),

            'expenses' => $this->can('view_expenses'),
            'expenses_manage' => $this->can('manage_expenses'),
            'expenses_delete' => $this->can('delete_expenses'),

            'revenue' => $this->can('view_revenue'),

            'staff_management' => $this->can('manage_staff'),

            'financial_data' => $this->canViewFinancialData(),
            'customer_details' => $this->canViewCustomerDetails()
        ];
    }
}
