# Profits page

The profits page (`pages/profits/show.blade.php`) is shared between estimates and sales:
- Routes: `pages.estimates.profits.show` and `pages.sales.profits.show`
- Controllers: `EstimateController::showProfits` / `SaleController::showProfits`
- Each line item has editable `cost_price`; `cost_total` is recalculated on save
- Live JS recalculation runs directly in the Blade file (not in `app.js`)
- Profit color thresholds: `< 20%` = red, `20–38%` = orange, `> 38%` = green (using inline hex colors, not Tailwind classes, for dynamic JS reliability)

