<?php

namespace App\Modules\Shop\Enums;

/** Why stock moved. The app shows these names; any other type is shown as raw text. */
enum MovementType: string
{
    case PurchaseReceipt = 'purchase_receipt';
    case Sale = 'sale';
    case SaleReturn = 'sale_return';
    case SaleVoid = 'sale_void';
    case StocktakeAdjust = 'stocktake_adjust';
    case DefectiveWriteoff = 'defective_writeoff';
    case OrderReserve = 'order_reserve';
    case OrderRelease = 'order_release';
}
