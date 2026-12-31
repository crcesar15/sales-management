<?php

declare(strict_types=1);

namespace App\Enums;

enum PermissionsEnum: string
{
    case DASHBOARD_PROFIT_VIEW = 'dashboard.profit.view';

    case BRANDS_VIEW = 'brand.view';
    case BRANDS_CREATE = 'brand.create';
    case BRANDS_EDIT = 'brand.edit';
    case BRANDS_DELETE = 'brand.delete';
    case BRANDS_RESTORE = 'brand.restore';

    case CATEGORIES_VIEW = 'category.view';
    case CATEGORIES_CREATE = 'category.create';
    case CATEGORIES_EDIT = 'category.edit';
    case CATEGORIES_DELETE = 'category.delete';
    case CATEGORIES_RESTORE = 'category.restore';

    case MEASUREMENT_UNITS_VIEW = 'measurement_unit.view';
    case MEASUREMENT_UNITS_CREATE = 'measurement_unit.create';
    case MEASUREMENT_UNITS_EDIT = 'measurement_unit.edit';
    case MEASUREMENT_UNITS_DELETE = 'measurement_unit.delete';
    case MEASUREMENT_UNITS_RESTORE = 'measurement_unit.restore';

    case PRODUCTS_MANAGE = 'product.manage';
    case PRODUCTS_VIEW = 'product.view';
    case PRODUCTS_CREATE = 'product.create';
    case PRODUCTS_EDIT = 'product.edit';
    case PRODUCTS_DELETE = 'product.delete';
    case PRODUCTS_RESTORE = 'product.restore';

    case ROLES_VIEW = 'role.view';
    case ROLES_CREATE = 'role.create';
    case ROLES_EDIT = 'role.edit';
    case ROLES_DELETE = 'role.delete';

    case USERS_VIEW = 'user.view';
    case USERS_CREATE = 'user.create';
    case USERS_EDIT = 'user.edit';
    case USERS_DELETE = 'user.delete';

    case STORE_VIEW = 'store.view';
    case STORE_CREATE = 'store.create';
    case STORE_EDIT = 'store.edit';
    case STORE_DELETE = 'store.delete';
    case STORE_RESTORE = 'store.restore';

    case INVENTORY_VIEW = 'inventory.view';
    case INVENTORY_EDIT = 'inventory.edit';

    case BATCHES_VIEW = 'batch.view';
    case BATCHES_EDIT = 'batch.edit';
    case STOCK_ADJUST = 'stock.adjust';

    case STOCK_ALERTS_VIEW = 'stock_alert.view';

    case STOCK_TRANSFERS_VIEW = 'stock_transfer.view';
    case STOCK_TRANSFERS_CREATE = 'stock_transfer.create';
    case STOCK_TRANSFERS_EDIT = 'stock_transfer.edit';
    case STOCK_TRANSFERS_CANCEL = 'stock_transfer.cancel';

    case SETTINGS_MANAGE = 'setting.manage';

    case ACTIVITY_LOGS_VIEW = 'activity_log.view';

    case VENDORS_VIEW = 'vendor.view';
    case VENDORS_CREATE = 'vendor.create';
    case VENDORS_EDIT = 'vendor.edit';
    case VENDORS_DELETE = 'vendor.delete';

    case CATALOG_VIEW = 'catalog.view';
    case CATALOG_CREATE = 'catalog.create';
    case CATALOG_EDIT = 'catalog.edit';
    case CATALOG_DELETE = 'catalog.delete';

    case PURCHASE_ORDERS_VIEW = 'purchase_order.view';
    case PURCHASE_ORDERS_CREATE = 'purchase_order.create';
    case PURCHASE_ORDERS_EDIT = 'purchase_order.edit';
    case PURCHASE_ORDERS_APPROVE = 'purchase_order.approve';

    case RECEPTION_ORDERS_VIEW = 'reception_order.view';
    case RECEPTION_ORDERS_CREATE = 'reception_order.create';
    case RECEPTION_ORDERS_EDIT = 'reception_order.edit';
    case RECEPTION_ORDERS_MANAGE = 'reception_order.manage';

    case CUSTOMERS_VIEW = 'customer.view';
    case CUSTOMERS_CREATE = 'customer.create';
    case CUSTOMERS_EDIT = 'customer.edit';
    case CUSTOMERS_DELETE = 'customer.delete';

    case POS_ACCESS = 'pos.access';

    case CASH_REGISTERS_VIEW = 'cash_register.view';
    case CASH_REGISTERS_CREATE = 'cash_register.create';
    case CASH_REGISTERS_EDIT = 'cash_register.edit';
    case CASH_REGISTERS_DELETE = 'cash_register.delete';

    case SHIFTS_VIEW = 'shift.view';
    case SHIFTS_VIEW_ALL = 'shift.view_all';
    case SHIFTS_OPEN = 'shift.open';
    case SHIFTS_CLOSE = 'shift.close';
    case SHIFTS_MANAGE = 'shift.manage';

    case CASH_MOVEMENTS_CREATE = 'cash_movement.create';

    case SALES_VIEW = 'sales.view';
    case SALES_VIEW_ALL = 'sales.view_all';
    case SALES_CREATE = 'sales.create';
    case SALES_MANAGE = 'sales.manage';
    case SALES_CORRECT_RECEIPT = 'sales.correct_receipt';
}
