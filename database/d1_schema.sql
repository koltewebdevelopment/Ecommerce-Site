-- Cloudflare D1 (SQLite) Schema for Ecommerce Site
-- Idempotent: safe to execute repeatedly without duplicates or errors.

CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL,
  password TEXT NOT NULL,
  type INTEGER NOT NULL DEFAULT 0,
  firstname TEXT NOT NULL DEFAULT '',
  lastname TEXT NOT NULL DEFAULT '',
  address TEXT NOT NULL DEFAULT '',
  contact_info TEXT NOT NULL DEFAULT '',
  photo TEXT NOT NULL DEFAULT '',
  status INTEGER NOT NULL DEFAULT 0,
  activate_code TEXT NOT NULL DEFAULT '',
  reset_code TEXT NOT NULL DEFAULT '',
  created_on TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS category (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  cat_slug TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS products (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  category_id INTEGER NOT NULL DEFAULT 0,
  name TEXT NOT NULL,
  description TEXT NOT NULL DEFAULT '',
  slug TEXT NOT NULL DEFAULT '',
  price REAL NOT NULL DEFAULT 0,
  photo TEXT NOT NULL DEFAULT '',
  date_view TEXT NOT NULL DEFAULT '0000-00-00',
  counter INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS cart (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL DEFAULT 0,
  product_id INTEGER NOT NULL DEFAULT 0,
  quantity INTEGER NOT NULL DEFAULT 1,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS sales (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL DEFAULT 0,
  pay_id TEXT NOT NULL DEFAULT '',
  sales_date TEXT NOT NULL DEFAULT '',
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS details (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  sales_id INTEGER NOT NULL DEFAULT 0,
  product_id INTEGER NOT NULL DEFAULT 0,
  quantity INTEGER NOT NULL DEFAULT 1,
  FOREIGN KEY (sales_id) REFERENCES sales(id) ON DELETE CASCADE
);

-- Indexes for query performance and uniqueness
CREATE UNIQUE INDEX IF NOT EXISTS idx_users_email ON users(email);
CREATE INDEX IF NOT EXISTS idx_users_type ON users(type);
CREATE INDEX IF NOT EXISTS idx_category_slug ON category(cat_slug);
CREATE INDEX IF NOT EXISTS idx_products_category_id ON products(category_id);
CREATE INDEX IF NOT EXISTS idx_products_slug ON products(slug);
CREATE INDEX IF NOT EXISTS idx_products_date_view ON products(date_view);
CREATE INDEX IF NOT EXISTS idx_cart_user_id ON cart(user_id);
CREATE INDEX IF NOT EXISTS idx_cart_product_id ON cart(product_id);
CREATE INDEX IF NOT EXISTS idx_sales_user_id ON sales(user_id);
CREATE INDEX IF NOT EXISTS idx_sales_date ON sales(sales_date);
CREATE INDEX IF NOT EXISTS idx_details_sales_id ON details(sales_id);
CREATE INDEX IF NOT EXISTS idx_details_product_id ON details(product_id);
