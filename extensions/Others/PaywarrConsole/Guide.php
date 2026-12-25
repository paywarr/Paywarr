<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Admin\Resources\CategoryResource\Pages as Category;
use App\Admin\Resources\ConfigOptionResource\Pages as ConfigOption;
use App\Admin\Resources\CouponResource\Pages as Coupon;
use App\Admin\Resources\GatewayResource\Pages as Gateway;
use App\Admin\Resources\InvoiceResource\Pages as Invoice;
use App\Admin\Resources\NotificationTemplateResource\Pages as Template;
use App\Admin\Resources\OrderResource\Pages as Order;
use App\Admin\Resources\ProductResource\Pages as Product;
use App\Admin\Resources\ServerResource\Pages as Server;
use App\Admin\Resources\ServiceResource\Pages as Service;
use App\Admin\Resources\TicketResource\Pages as Ticket;
use App\Admin\Resources\UserResource\Pages as User;

/**
 * How each kind of record is asked for: steps in the order staff think, with Paymenter's own fields placed by
 * name. A field named nowhere here lands in the last step, so a new Paymenter version never loses one.
 */
final class Guide
{
    /** address => [create page, edit page, heading for a new one, steps: label => [icon, what it settles, columns, fields]] */
    public const THINGS = [
        'products' => [Product\CreateProduct::class, Product\EditProduct::class, 'New product', [
            'Basics' => ['ri-price-tag-3-line', 'The name, and what customers read', 2, ['name', 'slug', 'description']],
            'Category and type' => ['ri-folder-3-line', 'Where it is in the shop, and what it is', 1, ['category_id']],
            'Prices' => ['ri-money-dollar-circle-line', 'What it costs, and how often', 1, ['tab:Pricing']],
            'Servers and integrations' => ['ri-server-line', 'What delivers it, and requests', 2, ['tab:Server']],
            'Terms' => ['ri-repeat-line', 'What goes with this type of product', 2, ['tab:Upgrades']],
            'Access and limits' => ['ri-key-2-line', 'What customers can watch, and how much at once', 2, []],
            'Options' => ['ri-equalizer-line', 'What customers can add', 1, []],
            'Appearance' => ['ri-image-line', 'The picture in the shop', 1, ['image']],
            'Availability' => ['ri-door-open-line', 'Who can buy it, and how many', 2, ['stock', 'per_user_limit', 'allow_quantity', 'hidden', 'email_template']],
        ]],
        'users' => [User\CreateUser::class, User\EditUser::class, 'New customer', [
            'Who it is' => ['ri-user-3-line', 'Name and email', 2, ['first_name', 'last_name', 'email']],
            'Signing in' => ['ri-lock-line', 'Password, confirmed email and what staff may do', 2, ['password', 'email_verified_at', 'tfa_secret', 'role_id']],
        ]],
        'services' => [Service\CreateService::class, Service\EditService::class, 'New subscription', [
            'Who and what' => ['ri-user-star-line', 'The customer and the product', 2, ['user_id', 'product_id', 'plan_id', 'quantity']],
            'Price' => ['ri-money-dollar-circle-line', 'What each period costs', 2, ['currency_code', 'price', 'coupon_id']],
            'Time and status' => ['ri-calendar-line', 'When it renews and whether it runs', 2, ['status', 'expires_at', 'suspend_hold_until']],
            'Payment agreement' => ['ri-bank-card-line', 'Automatic payment, if there is one', 2, ['billing_agreement_id', 'subscription_id']],
        ]],
        'invoices' => [Invoice\CreateInvoice::class, Invoice\EditInvoice::class, 'New invoice', [
            'Who and when' => ['ri-user-3-line', 'The customer, the dates and the status', 2, ['user_id', 'currency_code', 'created_at', 'due_at', 'status', 'number', 'send_email']],
            'What it is for' => ['ri-list-check-2', 'The lines and their prices', 1, ['items']],
        ]],
        'orders' => [Order\CreateOrder::class, Order\EditOrder::class, 'New order', [
            'Who buys' => ['ri-user-3-line', 'The customer and the currency', 2, ['user_id', 'currency_code']],
            'What they buy' => ['ri-shopping-bag-3-line', 'Products, plans and prices', 1, ['services']],
        ]],
        'coupons' => [Coupon\CreateCoupon::class, Coupon\EditCoupon::class, 'New coupon', [
            'The discount' => ['ri-coupon-3-line', 'The code and what it takes off', 2, ['code', 'type', 'value', 'applies_to', 'recurring']],
            'Who and when' => ['ri-timer-line', 'Limits, dates and products', 2, ['max_uses', 'max_uses_per_user', 'starts_at', 'expires_at', 'products']],
        ]],
        'categories' => [Category\CreateCategory::class, Category\EditCategory::class, 'New category', [
            'The category' => ['ri-folder-3-line', 'Name and place in the shop', 2, ['name', 'slug', 'parent_id', 'image']],
            'What customers read' => ['ri-text', 'Shown above its products', 1, ['description']],
        ]],
        'config-options' => [ConfigOption\CreateConfigOption::class, ConfigOption\EditConfigOption::class, 'New option', [
            'What it does' => ['ri-equalizer-line', 'What the choice changes for the customer', 1, ['paywarr_variable', 'env_variable']],
            'What customers read' => ['ri-text', 'The question, and how they answer', 2, ['name', 'description', 'type']],
            'The choices' => ['ri-list-radio', 'Each choice and its price', 1, ['tab:Options']],
            'Where it is used' => ['ri-price-tag-3-line', 'Its products, and who sees it', 2, ['products', 'upgradable', 'hidden']],
        ]],
        'gateways' => [Gateway\CreateGateway::class, Gateway\EditGateway::class, 'New payment method', [
            'The method' => ['ri-bank-card-line', 'The provider and the name customers see', 2, ['extension', 'name']],
            'Connection' => ['ri-plug-2-line', 'Keys, addresses and network', 1, []],
        ]],
        'servers' => [Server\CreateServer::class, Server\EditServer::class, 'New service server', [
            'The server' => ['ri-server-line', 'What it is and its name here', 2, ['extension', 'name']],
            'Connection' => ['ri-plug-2-line', 'Address and keys', 1, []],
        ]],
        'notification-templates' => [Template\CreateNotificationTemplate::class, Template\EditNotificationTemplate::class, 'New template', [
            'When it is sent' => ['ri-notification-3-line', 'The event and whether it is on', 2, ['key', 'enabled', 'edit_preference_message']],
            'What it says' => ['ri-mail-line', 'The mail and the message in the shop', 1, []],
        ]],
        // Answering a ticket keeps Paymenter's own conversation page.
        'tickets' => [Ticket\CreateTicket::class, null, 'New ticket', [
            'Who and what' => ['ri-user-3-line', 'The customer, the subject and how urgent it is', 2, ['user_id', 'subject', 'service_id', 'department', 'priority', 'status', 'assigned_to']],
            'Message' => ['ri-chat-3-line', 'The first message', 1, ['message']],
        ]],
    ];

    /** Fields another page may fill in through the address, e.g. from a customer. */
    public const PREFILL = ['user_id', 'product_id', 'extension', 'category_id', 'server_id'];

    /** The Livewire class that guides a page. @return class-string|null */
    public static function component(string $thing, bool $new): ?string
    {
        $page = self::THINGS[$thing][$new ? 0 : 1] ?? null;
        // A page another Paymenter version does not have: that kind of record keeps Paymenter's own way.
        return $page !== null && class_exists($page) ? __NAMESPACE__ . '\\Guided\\' . class_basename($page) : null;
    }
}
