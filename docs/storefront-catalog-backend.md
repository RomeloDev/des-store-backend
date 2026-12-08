# Storefront catalog backend

## Scope and project context

This stage serves read-only storefront catalog and product pages from Laravel.
The backend uses Laravel 13, MySQL for local development, and SQLite in memory
for tests. Use the existing `routes/api.php` entry point. Next.js renders the
storefront. Laravel owns product prices, publication status, and branch stock.

Appliances will support checkout. Motorcycles and Bajaj models will support
inquiries. E-bikes are browsable while their purchase action is decided.
Checkout, inquiry submission, and review moderation are later milestones.

## Catalog decisions

- Store one primary category per product. A parent category includes products
  in its descendants when browsing.
- Use Appliances, E-bikes, Motorcycles, and Bajaj as roots. Air Conditioning,
  Laundry, and TV & Audio can be storefront shortcuts to existing children
  under Appliances. Give Kitchen Appliances a category even before it has
  subcategories.
- Keep brand records separate from category records. Hatasu, Honda, Yamaha,
  Suzuki, Kawasaki, Sharp, and Panasonic are brands. RE, Maxima Z, and Maxima
  Cargo are child categories under Bajaj so they can act as model-family filters.
- Store prices as integer centavos. The API can send a decimal string and the
  currency code PHP for display.
- A zero inventory quantity means out of stock. A missing row means availability
  is unknown. Keep quantities per branch and derive display labels from them.

## Implemented schema and seed data

The schema milestone is complete. The local development migrations and catalog
seeders were run successfully by the developer.

| Table | Key fields and decisions |
| --- | --- |
| categories | ID, nullable parent ID, name, unique slug, timestamps. |
| brands | ID, name, unique slug, timestamps. |
| products | Category ID, brand ID, kind, unique SKU, unique slug, name, short and long descriptions, price in centavos, specifications JSON, and status. New products default to draft. The category and status index supports catalog filtering. |
| product_images | Product ID, required path, optional alt text, sort order, and timestamps. Use the first image as the cover. |
| branches | Unique slug, name, city, province, and active status. One record per store. |
| branch_inventory | Product ID, branch ID, required whole-number quantity, and timestamps. The product and branch pair is unique. |

Seeder order for a fresh development database:

1. `CategorySeeder` creates Appliances, Air Conditioning, and Window Type.
2. `BrandSeeder` creates Samsung, LG, Sharp, and Panasonic.
3. `ProductSeeder` adds the Sharp AF-T522CM and Panasonic CW-N620JPH fixtures.
4. `BranchSeeder` creates the Bohol and Cebu fixtures.
5. `BranchInventorySeeder` adds sample counts of 10 in Bohol and 20 in Cebu
   for its target product.

There is a follow-up in `BranchInventorySeeder`: resolve the intended product
by SKU before inserting stock. The current seeder uses product ID `1`. That ID
can belong to another product when the database already contains rows. Fail with
a clear message if a required product or branch is missing. Add a gallery fixture
for the product detail demo once the product image model is ready.

Use ordered specification sections with label/value rows so the Sharp and
Panasonic examples can share one display component. Keep searchable fields,
such as category and brand, in regular columns. Until reviews exist, return a
review count of zero and an average of null.

## Next milestone. Eloquent models

A model is the PHP class that reads a row from a table. A relationship tells
Laravel how to follow a foreign key to another model. Build the models under
`app/Models` in small groups.

| Order | Model | Relationships and configuration |
| --- | --- | --- |
| 1 | Category | `parent()` belongs to Category through `parent_id`. `children()` has many Category rows through `parent_id`. Add `products()` when Product exists. |
| 1 | Brand | Add `products()` as a has-many relationship when Product exists. |
| 2 | Product | `category()` belongs to Category. `brand()` belongs to Brand. Cast `specifications` to an array and `price_centavos` to an integer. |
| 3 | ProductImage | `product()` belongs to Product. Add `Product::images()` and order the gallery by `sort_order`, then ID for consistent ordering if positions tie. |
| 4 | Branch | Cast `is_active` to boolean. Add `inventoryRows()` as a has-many relationship when BranchInventory exists. |
| 4 | BranchInventory | Set the table name explicitly to `branch_inventory`. Add `product()` and `branch()` as belongs-to relationships, cast `quantity` to integer, and add `Product::inventoryRows()`. |

Start with Category. Its `parent()` method returns a `BelongsTo` and its
`children()` method returns a `HasMany`. Both must name `parent_id`
because both sides point to the same table. The first check is that Window Type
can find Air Conditioning, Appliances has Air Conditioning as a direct child,
and Appliances has a null parent.

After that, check that each product can load its brand and category, its JSON
specifications come back as an array, and its stock rows point to the correct
branches. Test the image relationship after adding a gallery fixture. The
product detail API comes after these model checks.

[Laravel 13 relationships](https://laravel.com/docs/13.x/eloquent-relationships) ·
[Laravel 13 attribute casting](https://laravel.com/docs/13.x/eloquent-mutators#attribute-casting)

## Read API

- `GET /api/v1/storefront/categories` returns the category tree.
- `GET /api/v1/storefront/products` returns paginated published product cards.
- `GET /api/v1/storefront/products/{slug}` returns the published product detail,
  its gallery, specification sections, and stock by active branch.

Build the detail endpoint first. Return an explicit public shape with a Laravel
API Resource. Test that drafts return 404 and that zero stock remains distinct
from unknown availability.

## Lesson 1. Categories migration

A migration is a versioned description of a database change. The `up()` method
applies the change. The `down()` method reverses it. A foreign key is a database
rule that checks whether a referenced record exists.

Run this from the Laravel project to generate the starter file.

```powershell
php artisan make:migration create_categories_table --create=categories --no-interaction
```

Open the generated file under `database/migrations` and fill in `up()` using
`Schema::create('categories', ...)`. Use the users migration as a syntax reference.

| Column | What to describe with the schema builder |
| --- | --- |
| id | The primary key Laravel generates with `id()`. |
| parent_id | A nullable foreign ID pointing to `categories.id`. Restrict deletion while that category has children. |
| name | A required string for the visible label. |
| slug | A required, globally unique URL name, such as `window-type`. |
| created_at, updated_at | The standard timestamp pair. |

Hint for the foreign key. Start with `foreignId('parent_id')`, apply
`nullable()` before `constrained('categories')`, then choose
`restrictOnDelete()`. Pass the table name explicitly because `parent_id`
doesn't identify the target table. In `down()`, drop the categories table.

These example IDs illustrate immediate parents. Real IDs will be assigned when
we seed rows in a later lesson.

| id | name | parent_id |
| --- | --- | --- |
| 1 | Appliances | NULL |
| 2 | Air Conditioning | 1 |
| 3 | Window Type | 2 |

After reviewing your migration, use `php artisan migrate --pretend --no-interaction`
to inspect the SQL. Then use `php artisan migrate --no-interaction` on the local
development database and `php artisan migrate:status --no-interaction` to verify it.
When adding sample data later, check that a root can omit its parent, a child can
reference an existing parent, and a duplicate slug or nonexistent parent fails.

[Laravel 13 migrations](https://laravel.com/docs/13.x/migrations#foreign-key-constraints)
