<?php

namespace App\Support;

/** Plan e on/off kora jay emon shob feature. Notun feature = ekhane ek line + ROUTES. */
class Features
{
    public const ALL = [
        'manual_booking' => ['Manual booking', 'Book slots from the admin panel'],
        'dues'           => ['Dues', 'Track and collect unpaid amounts'],
        'closed_dates'   => ['Closed dates', 'Close days or hours'],
        'sports'         => ['Sports', 'Football, badminton and other categories'],
        'gallery'        => ['Gallery', 'Photo gallery on the website'],
        'push'           => ['Booking alerts', 'Phone and laptop notifications for admins'],
        'income'         => ['Income', 'Record other income'],
        'expenses'       => ['Expenses', 'Record expenses with receipts'],
        'reports'        => ['Reports', 'Printable reports'],
        'shop'           => ['Shop', 'Sell drinks and items, with stock and dues'],
        'offers'         => ['Offers', 'Discounts by date and time'],
        'staff'          => ['Staff', 'Staff list and salary'],
        'sms'            => ['Booking SMS', 'SMS to the customer when a booking is confirmed'],
        'customers'      => ['Customers and offer SMS', 'Customer list and bulk SMS'],
        'theme'          => ['Own colors', 'Choose any brand color for the website and panel'],
        'gateway'        => ['bKash and Nagad gateway', 'Automatic payment and confirmation'],
    ];

    /** route name prefix => jekono ekta feature thaklei cholbe */
    private const ROUTES = [
        'admin.book-slot.'        => ['manual_booking'],
        'admin.dues.'             => ['dues'],
        'admin.closed-dates.'     => ['closed_dates'],
        'admin.manage-sports.'    => ['sports'],
        'admin.gallery.'          => ['gallery'],
        'admin.push.'             => ['push'],
        'admin.income.'           => ['income'],
        'admin.expenses.'         => ['expenses'],
        'admin.reports.'          => ['reports'],
        'admin.shop.'             => ['shop'],
        'admin.offers.'           => ['offers'],
        'admin.staff.'            => ['staff'],
        'admin.sms.'              => ['sms', 'customers'],
        'admin.customers.'        => ['customers'],
        'admin.payment-gateways.' => ['gateway'],
    ];

    /** Report type => feature (na thakle shudhu "reports" lage) */
    public const REPORTS = [
        'income' => 'income', 'expenses' => 'expenses', 'staff' => 'staff', 'shop' => 'shop',
        'customers' => 'customers', 'dues' => 'dues', 'discounts' => 'offers',
    ];

    public static function routeAllowed(?string $route): bool
    {
        foreach (self::ROUTES as $prefix => $any) {
            if (str_starts_with((string) $route, $prefix)) {
                return array_intersect($any, Tenancy::features()) !== [];
            }
        }

        return true;
    }

    public static function reportAllowed(string $type): bool
    {
        return ! isset(self::REPORTS[$type]) || Tenancy::can(self::REPORTS[$type]);
    }
}
