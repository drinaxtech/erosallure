"""SQLite relational fixture for category membership and aggregation semantics (not a Laravel/MySQL integration test)."""
import sqlite3
c=sqlite3.connect(':memory:')
c.executescript('''
CREATE TABLE products (id INTEGER PRIMARY KEY, parent_id INTEGER);
CREATE TABLE product_categories (product_id INTEGER, category_id INTEGER);
CREATE TABLE category_products (product_id INTEGER, views INTEGER, additions INTEGER, purchased INTEGER);
INSERT INTO products VALUES (1,NULL),(2,1),(3,NULL),(4,NULL);
INSERT INTO product_categories VALUES (1,10),(1,11),(1,10),(2,10),(2,12),(3,10);
INSERT INTO category_products VALUES (1,4,0,0),(2,0,2,2),(2,0,1,1),(3,1,1,0),(4,8,1,1);
''')
# Mirrors the category query's UNION DISTINCT and aggregation over all product rows.
actual=c.execute('''SELECT membership.category_id,SUM(views),SUM(additions),SUM(purchased)
FROM category_products JOIN (
 SELECT product_id,category_id FROM product_categories
 UNION SELECT variant.id AS product_id,pc.category_id FROM products AS variant
 JOIN product_categories AS pc ON pc.product_id=variant.parent_id
) AS membership ON membership.product_id=category_products.product_id
GROUP BY membership.category_id ORDER BY membership.category_id''').fetchall()
assert actual==[(10,5,4,3),(11,4,3,3),(12,0,3,3)],actual
print('PASS category membership: duplicate rows deduplicated, parent categories inherited, direct variant categories retained, uncategorized excluded, overlapping categories not store totals')
