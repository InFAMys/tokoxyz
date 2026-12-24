# Delete Behavior Changes

How deletions behave in Toko XYZ, what changed on 2026-12-15, and the reasoning.
Scope: soft vs hard delete across the models, plus the guards added.

## Summary table (after today)

| Entity | Delete type | Children / dependents | Guard before delete |
|---|---|---|---|
| `barangs` | Soft (`deleted_at`) | Carts/orders tolerate trashed rows; files removed from disk | none |
| `varians` (was `ukurans`) | Soft | cart rows keep working (`withTrashed` aware) | none |
| `kategoris` | Soft | **unchanged** — barangs NOT cascaded (see below) | none (was `->first()` → fatal on bad id, now still `->first()`) |
| `brands` | Soft | **unchanged** — barangs NOT cascaded; logo file removed | none |
| `diskons` | **Hard delete (changed today)** | none (no FK, code reused) | none |
| `pegawais` | Soft | order history preserved via `withTrashed()` relation | **NEW**: blocked if active orders |
| `alamat` | Soft | referenced by `pesanan` | ownership check |
| `customers` | Hard (no SoftDeletes) | cascade via FK `ON DELETE CASCADE` | n/a |
| `keranjang` | Hard | n/a | ownership check |
| `membership` | Hard | n/a | n/a |

## Changed today

### 1. `diskons`: soft delete → hard delete
- **Before:** `Diskon` used the `SoftDeletes` trait. `deleteDiskon` called `->delete()`, which only set `deleted_at`. Rows stayed in the table.
- **Problem:** the DB unique index `diskons_kode_diskon_unique` (on `kode_diskon` alone) counted those hidden rows. Re-creating a promo code that had ever been deleted failed with "Kode Diskon sudah dipakai", even though no live diskon used it. Verified: `RAMADAN` (id 9), `DISKON30` (id 31) and 8 others were blocking.
- **After:**
  - `app/Models/Diskon.php`: removed `SoftDeletes` trait + import; now `use HasFactory, Notifiable;`.
  - `app/Http/Controllers/Owner/KelolaDiskonController.php::deleteDiskon`: `->first()` → `->firstOrFail()->delete()`. `delete()` is now a true DELETE.
  - Migration `2026_12_15_120000_purge_and_drop_deleted_at_from_diskons.php`: deletes all previously soft-deleted rows, then drops the `deleted_at` column.
- **Why safe:** nothing references `diskons` by FK. `pesanan.kode_diskon` stores the code as a plain varchar snapshot, and `DiscountAvailable` notifications store a JSON copy of the fields (`data` column) rather than a row reference. So no orphan/cascade concerns.
- **Reversible:** the 10 purged rows are gone permanently. `down()` re-adds the column but cannot restore data.

### 2. `pegawais`: delete blocked while active orders exist
- **Before:** `deletePegawai` soft-deleted any employee unconditionally, even one still processing orders. Combined with the old relation lookup (no `withTrashed`), their assignments in the processor column silently vanished or threw.
- **After:** `KelolaPegawaiController::deletePegawai` uses `firstOrFail()` and refuses when the employee still owns orders in a non-final status:
  `pending`, `paid`, `processed`, `shipping`, `delivered`, `cancel_pending`.
  Refusal returns `back()->withErrors(['pegawai' => ...])`, surfaced through the shared toast collector.
- **Final statuses allow deletion:** `expired`, `cancelled`, `refunded`, `partially_refunded`, `deny`, `completed`.
- **Why `cancel_pending` is blocked:** the order still needs an employee to approve or reject the cancellation; removing the account would strand it.

### 3. Order processor names preserved (delete-adjacent fix)
- `pesanan.id_pegawai` FK is `ON DELETE SET NULL`, but soft delete never fires it — the id stays, yet the default Eloquent scope hid trashed employees, so `$checkout->pegawai` resolved to `NULL`.
- `app/Models/Checkout.php::pegawai()` now chains `->withTrashed()`, so old orders keep showing who processed them. Views also mark `(dihapus)` / `(akun sudah dihapus)` when the employee row is trashed.

## Deliberately NOT changed

- **Kategori / brand deletes do not cascade to their barangs.** A brand or category is currently only soft-deleted, so the FK `ON DELETE CASCADE` never fires and its barangs stay live. There are 32 such live `Disembunyikan` barangs under 8 soft-deleted categories. Left as-is per decision: the orphans are hidden, not sold, and the behavior is treated as intentional "orphan trash". Revisit only if it starts leaking to customers.
- **No `nama_pemroses` snapshot column** was added. The `withTrashed()` relation covers every real case because nothing in the codebase hard-deletes `pegawais` (only commented-out `forceDelete()` lines exist). Add the snapshot only if hard delete of employees is ever introduced.

## Status of other delete entry points

- `deleteBrand`: still removes the logo file and blanks `logo` before soft-deleting. Minor oddity (file lost even though the row is restorable) — untouched.
- `deleteKategori`: still uses `->first()`, which fatals on an unknown id. Untouched.
