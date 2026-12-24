# What We Fixed Today — Plain English (2026-12-15)

A simple explanation of today's changes, written for someone new to the project.
No deep technical background needed.

## First, one word you need to know: "soft delete"

When you delete something in this app, most of the time it is **not really gone**.

Instead of removing the row from the database, the app just writes today's date into a hidden
column called `deleted_at`. Think of it like moving a file to the Recycle Bin:

- The row is still there.
- Normal app screens stop showing it (they ignore rows where `deleted_at` is filled).
- Nothing is actually destroyed, so it can be restored later.

This is called a **soft delete**. A **hard delete** is when the row is truly removed forever.

Almost everything in this project uses soft delete: products (`barangs`), product variants,
categories, brands, employees (`pegawais`), addresses, and promos (`diskons`).

---

## The bug people reported

> "When I delete an employee, the order's 'processed by' name changes."

Here is what was going on:

1. Every order stores **which employee handled it**.
2. When that employee was soft-deleted, the order still pointed to them — but the app stopped
   recognizing deleted employees in that spot.
3. So the order screen showed a blank dash (`-`) or, in one screen, actually **crashed with an
   error page**.

### The fix (simple)
We told the order screen: *"even if this employee was deleted, still show their name."*
So old orders keep showing who handled them. If the employee is deleted, we now add a small
note `(dihapus)` next to the name so it's clear.

**One small rule of thumb this revealed:** *"who processed this order"* is history. It should
never disappear just because an account was removed. Names are kept; the account is just hidden.

---

## Guard 1: You can't delete an employee who is still busy

**Before:** you could delete an employee even while they were still processing live orders.
Then nobody could tell who was handling those orders.

**Now:** if that employee still has orders that are **not finished**, the app refuses and shows
a message like:

> "Akun tidak bisa dihapus: masih memproses pesanan aktif."

Orders are considered "still active" when they are: waiting for payment, waiting for
confirmation, being processed, being shipped, delivered, or waiting on a cancellation decision.

Once all their orders are finished (completed, cancelled, expired, refunded, rejected), the
employee can be deleted normally.

**Why it matters:** deleting the only employee who could approve a cancellation would leave that
order stuck with nobody able to finish it.

---

## Guard 2: Username reuse

Two employees had a confusing rule baked in: once a username was used and the account deleted,
you could **never use that username again**, even though it was free.

**Now:** a username is only "taken" by a **live** account. Delete an employee, and their old
username becomes available again.

We also fixed a hidden bug here: the edit form was checking the username against the wrong
identifier (`id` instead of `id_pegawai`), so a tiny change could silently fail validation.
That is corrected too.

---

## Promos (`diskon`): soft delete → hard delete

### The problem
Promos had a rule that a **promo code must be unique**. But because deleted promos were only
*hidden* (soft delete), the uniqueness check still counted them.

Result: once you used a code like `RAMADAN` and deleted it, creating a new promo with the code
`RAMADAN` was **impossible** — the app kept saying the code was already used, but no visible
promo was using it. That is confusing and wrong.

### The fix
- Promos now use **real delete** (hard delete). No more hiding.
- We ran a one-time cleanup that removed the old hidden promo rows and their leftover
  `deleted_at` column. This **freed 10 promo codes** (`RAMADAN`, `DISKON30`, and others) that
  had been stuck.
- Deleting a promo now really removes it, and the code can be used again immediately.

**Is this safe?** Yes. Nothing in the database links back to a promo row, and no paid order
depends on the promo row existing (orders save their own copy of the code and amounts). So a real
delete causes no broken links.

**Be aware:** a hard delete is permanent. The old hidden rows we cleaned up could not be
restored. That is the trade-off you accepted for making codes reusable.

---

## What we deliberately did NOT change

### Deleting a category or brand does not delete its products
Categories and brands are still soft-deleted, and their products are **not** deleted along with
them. There are currently 32 hidden leftover products under deleted categories.

We left this alone on purpose: those products are already hidden from customers, so they do no
harm. If they ever start showing up where they shouldn't, we can revisit.

---

## The bottom line

| Change | Effect |
|---|---|
| Old orders keep the processor's name | No more blank dash or error page |
| Busy employees can't be deleted | No stranded orders |
| Usernames are reusable after deleting an account | Less frustrating for owners |
| Promos are really deleted | Promo codes can be reused |
| Categories/brands still keep their products | Intentional, harmless for now |

Everything was tested (16 tests passing) and the change is safe to use.

---

For the technical version, see:
- `docs/delete-behavior-changes.md` — full before/after of delete rules.
- `docs/session-2026-12-15.md` — file-by-file change list.
