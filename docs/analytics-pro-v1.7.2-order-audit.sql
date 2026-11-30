-- READ ONLY. Replace the placeholder with the test order number from the admin dashboard.
-- No customer details, item names, addresses, payment credentials or transaction payloads.
SET @order_number = 'REPLACE_WITH_TEST_ORDER_NUMBER';
SELECT o.increment_id AS order_number, o.status, o.order_currency_code AS currency,
       o.total_qty_ordered AS quantity, o.sub_total, o.discount_amount,
       o.shipping_amount, o.tax_amount, o.grand_total AS ads_order_value,
       ROUND(o.grand_total - o.shipping_amount - o.tax_amount, 4) AS ga4_merchandise_value,
       o.grand_total_invoiced, o.grand_total_refunded,
       (SELECT p.method FROM tbl_order_payment p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS payment_method,
       (SELECT COUNT(*) FROM tbl_invoices i WHERE i.order_id = o.id) AS invoice_count,
       (SELECT COUNT(*) FROM tbl_invoices i WHERE i.order_id = o.id AND i.state = 'paid') AS paid_invoice_count,
       (SELECT COUNT(*) FROM tbl_invoices i WHERE i.order_id = o.id AND (i.state IS NULL OR i.state <> 'paid')) AS nonpaid_invoice_count,
       (SELECT COALESCE(SUM(i.grand_total),0) FROM tbl_invoices i WHERE i.order_id = o.id AND i.state = 'paid') AS paid_invoice_total
FROM tbl_orders o WHERE o.increment_id = @order_number;
