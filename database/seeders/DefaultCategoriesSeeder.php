<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Support\CategoryIcons;
use Illuminate\Database\Seeder;

class DefaultCategoriesSeeder extends Seeder
{
    /** Colours several categories share. */
    private const BROWN = '#795548';

    private const SAVINGS_GREEN = '#388e3c';

    /**
     * The built-in (system) categories every user sees. The first 18 are the
     * web's originals; the rest are the Margin app's list, which adds
     * everyday Nigerian spending (generator fuel, aso-ebi, tithes, ajo,
     * home remittances...). Icons are keys of {@see CategoryIcons}.
     *
     * @var list<array{name: string, type: string, color: string, icon: string}>
     */
    public const CATEGORIES = [
        // The web's originals.
        ['name' => 'Salary', 'type' => 'income', 'color' => '#10b981', 'icon' => 'briefcase'],
        ['name' => 'Freelance', 'type' => 'income', 'color' => '#059669', 'icon' => 'laptop'],
        ['name' => 'Investment Returns', 'type' => 'income', 'color' => '#047857', 'icon' => 'trending-up'],
        ['name' => 'Business Income', 'type' => 'income', 'color' => '#065f46', 'icon' => 'office'],
        ['name' => 'Other Income', 'type' => 'income', 'color' => '#064e3b', 'icon' => 'cash'],
        ['name' => 'Housing', 'type' => 'expense', 'color' => '#ef4444', 'icon' => 'home'],
        ['name' => 'Transportation', 'type' => 'expense', 'color' => '#dc2626', 'icon' => 'car'],
        ['name' => 'Food & Dining', 'type' => 'expense', 'color' => '#b91c1c', 'icon' => 'dining'],
        ['name' => 'Healthcare', 'type' => 'expense', 'color' => '#991b1b', 'icon' => 'medical-bag'],
        ['name' => 'Entertainment', 'type' => 'expense', 'color' => '#7f1d1d', 'icon' => 'film'],
        ['name' => 'Shopping', 'type' => 'expense', 'color' => '#f97316', 'icon' => 'shopping-bag'],
        ['name' => 'Personal Care', 'type' => 'expense', 'color' => '#ea580c', 'icon' => 'spa'],
        ['name' => 'Education', 'type' => 'expense', 'color' => '#c2410c', 'icon' => 'graduation-cap'],
        ['name' => 'Insurance', 'type' => 'expense', 'color' => '#9a3412', 'icon' => 'shield'],
        ['name' => 'Taxes', 'type' => 'expense', 'color' => '#7c2d12', 'icon' => 'receipt'],
        ['name' => 'Savings & Investments', 'type' => 'expense', 'color' => '#3b82f6', 'icon' => 'piggy-bank'],
        ['name' => 'Debt Payments', 'type' => 'expense', 'color' => '#1d4ed8', 'icon' => 'card'],
        ['name' => 'Miscellaneous', 'type' => 'expense', 'color' => '#6b7280', 'icon' => 'shapes'],

        // From the Margin app: everyday Nigerian spending.
        // Housing and home
        ['name' => 'Rent/Mortgage', 'type' => 'expense', 'color' => self::BROWN, 'icon' => 'home'],
        ['name' => 'Estate/Service Charge', 'type' => 'expense', 'color' => '#8d6e63', 'icon' => 'office'],
        ['name' => 'Generator Fuel/Diesel', 'type' => 'expense', 'color' => '#5d4037', 'icon' => 'generator'],
        ['name' => 'Power (Electricity)', 'type' => 'expense', 'color' => '#ffb300', 'icon' => 'bolt'],
        ['name' => 'Water (Borehole/Tanker)', 'type' => 'expense', 'color' => '#2196f3', 'icon' => 'water-drop'],
        ['name' => 'Repairs & Maintenance', 'type' => 'expense', 'color' => '#607d8b', 'icon' => 'wrench'],
        // Transport
        ['name' => 'Fuel (Car)', 'type' => 'expense', 'color' => '#2196f3', 'icon' => 'fuel-pump'],
        ['name' => 'Bolt/Uber', 'type' => 'expense', 'color' => '#1976d2', 'icon' => 'car'],
        ['name' => 'Danfo/BRT/Keke', 'type' => 'expense', 'color' => '#03a9f4', 'icon' => 'bus'],
        ['name' => 'Car Maintenance', 'type' => 'expense', 'color' => '#455a64', 'icon' => 'wrench'],
        ['name' => 'Parking', 'type' => 'expense', 'color' => '#546e7a', 'icon' => 'parking'],
        // Food and groceries
        ['name' => 'Market/Groceries (Foodstuff)', 'type' => 'expense', 'color' => '#4caf50', 'icon' => 'cart'],
        ['name' => 'Eating/Dine Out', 'type' => 'expense', 'color' => '#8bc34a', 'icon' => 'dining'],
        ['name' => 'Snacks/Small Chops', 'type' => 'expense', 'color' => '#cddc39', 'icon' => 'coffee'],
        ['name' => 'Drinks/Beverage', 'type' => 'expense', 'color' => self::BROWN, 'icon' => 'wine'],
        ['name' => 'Cooking Gas', 'type' => 'expense', 'color' => '#ff9800', 'icon' => 'flame'],
        // Communication
        ['name' => 'Data (Airtime/Bundle)', 'type' => 'expense', 'color' => '#9c27b0', 'icon' => 'smartphone'],
        ['name' => 'Phone Calls', 'type' => 'expense', 'color' => '#7b1fa2', 'icon' => 'phone'],
        ['name' => 'WiFi/Internet', 'type' => 'expense', 'color' => '#673ab7', 'icon' => 'globe'],
        ['name' => 'DSTV/GoTV/Showmax', 'type' => 'expense', 'color' => '#512da8', 'icon' => 'tv'],
        // Social and giving
        ['name' => 'Aso-Ebi', 'type' => 'expense', 'color' => '#e91e63', 'icon' => 'dress'],
        ['name' => 'Owambe/Party Contributions', 'type' => 'expense', 'color' => '#c2185b', 'icon' => 'party'],
        ['name' => 'Spraying/Cash Gifts', 'type' => 'expense', 'color' => '#9c27b0', 'icon' => 'gift'],
        ['name' => 'Tithes/Offerings', 'type' => 'expense', 'color' => '#7b1fa2', 'icon' => 'church'],
        ['name' => 'Charity/Sadaqah (Zakat)', 'type' => 'expense', 'color' => '#6a1b9a', 'icon' => 'mosque'],
        ['name' => 'Birthday/Anniversary Gifts', 'type' => 'expense', 'color' => '#ad1457', 'icon' => 'gift'],
        // Family
        ['name' => 'Home Remittance (Parents/Siblings)', 'type' => 'expense', 'color' => '#00838f', 'icon' => 'money-send'],
        ['name' => 'School Fees (Dependants)', 'type' => 'expense', 'color' => '#00acc1', 'icon' => 'books'],
        ['name' => 'Childcare (Dependants)', 'type' => 'expense', 'color' => '#00acc1', 'icon' => 'baby'],
        ['name' => 'Family Emergency', 'type' => 'expense', 'color' => '#006064', 'icon' => 'hospital'],
        ['name' => 'Extended Family Support', 'type' => 'expense', 'color' => '#0097a7', 'icon' => 'family'],
        // Health
        ['name' => 'Hospital/Clinic', 'type' => 'expense', 'color' => '#f44336', 'icon' => 'hospital'],
        ['name' => 'Pharmacy', 'type' => 'expense', 'color' => '#e53935', 'icon' => 'pill'],
        ['name' => 'Health Insurance (HMO)', 'type' => 'expense', 'color' => '#d32f2f', 'icon' => 'shield-plus'],
        ['name' => 'Gym/Fitness', 'type' => 'expense', 'color' => '#c62828', 'icon' => 'dumbbell'],
        // Personal care
        ['name' => 'Hair/Barber', 'type' => 'expense', 'color' => '#ff4081', 'icon' => 'scissors'],
        ['name' => 'Clothes & Fashion', 'type' => 'expense', 'color' => '#e91e63', 'icon' => 'shirt'],
        ['name' => 'Skincare/Cosmetics', 'type' => 'expense', 'color' => '#ec407a', 'icon' => 'lipstick'],
        ['name' => 'Laundry/Dry Cleaning', 'type' => 'expense', 'color' => '#ab47bc', 'icon' => 'laundry-basket'],
        // Education and growth
        ['name' => 'Books/Courses', 'type' => 'expense', 'color' => '#00bcd4', 'icon' => 'book-open'],
        ['name' => 'Professional Certifications', 'type' => 'expense', 'color' => '#0097a7', 'icon' => 'graduation-cap'],
        ['name' => 'Conferences', 'type' => 'expense', 'color' => '#00838f', 'icon' => 'users'],
        ['name' => 'Personal Development', 'type' => 'expense', 'color' => '#006064', 'icon' => 'trending-up'],
        // Savings and investments
        ['name' => 'Ajo/Esusu (Thrift)', 'type' => 'expense', 'color' => '#4caf50', 'icon' => 'piggy-bank'],
        ['name' => 'Emergency Fund', 'type' => 'expense', 'color' => '#3f51b5', 'icon' => 'lifebuoy'],
        ['name' => 'Savings', 'type' => 'expense', 'color' => self::SAVINGS_GREEN, 'icon' => 'money-bag'],
        ['name' => 'Stock Market (NGX)', 'type' => 'expense', 'color' => self::SAVINGS_GREEN, 'icon' => 'trending-up'],
        ['name' => 'Fixed Deposit', 'type' => 'expense', 'color' => '#2e7d32', 'icon' => 'bank'],
        ['name' => 'Crypto', 'type' => 'expense', 'color' => '#1b5e20', 'icon' => 'bitcoin'],
        ['name' => 'Investments', 'type' => 'expense', 'color' => self::SAVINGS_GREEN, 'icon' => 'chart-bar'],
        // Entertainment
        ['name' => 'Streaming Subscriptions', 'type' => 'expense', 'color' => '#673ab7', 'icon' => 'tv'],
        ['name' => 'Cinema', 'type' => 'expense', 'color' => '#5e35b1', 'icon' => 'film'],
        ['name' => 'Gaming', 'type' => 'expense', 'color' => '#512da8', 'icon' => 'gamepad'],
        ['name' => 'Events/Concerts', 'type' => 'expense', 'color' => '#4527a0', 'icon' => 'music'],
        ['name' => 'Betting (Track Only)', 'type' => 'expense', 'color' => '#7e57c2', 'icon' => 'dice'],
        // Business and side hustle
        ['name' => 'Inventory/Stock', 'type' => 'expense', 'color' => self::BROWN, 'icon' => 'box'],
        ['name' => 'Business Transport', 'type' => 'expense', 'color' => '#6d4c41', 'icon' => 'truck'],
        ['name' => 'Marketing/Ads', 'type' => 'expense', 'color' => '#5d4037', 'icon' => 'megaphone'],
        ['name' => 'Tools/Equipment', 'type' => 'expense', 'color' => '#4e342e', 'icon' => 'wrench'],
        // Income
        ['name' => 'Side Hustle', 'type' => 'income', 'color' => '#00bcd4', 'icon' => 'laptop'],
        ['name' => 'Gifts/Cash', 'type' => 'income', 'color' => '#00796b', 'icon' => 'gift'],
    ];

    /**
     * Adds the categories that are missing. One that's already there keeps
     * its name and colour; it only gets an icon if it has none.
     */
    public function run(): void
    {
        foreach (self::CATEGORIES as $category) {
            $existing = Category::firstOrCreate(
                ['name' => $category['name'], 'type' => $category['type'], 'user_id' => null],
                ['color' => $category['color'], 'icon' => $category['icon']]
            );

            if ($existing->icon === null) {
                $existing->update(['icon' => $category['icon']]);
            }
        }
    }
}
