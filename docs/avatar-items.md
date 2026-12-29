# How to add an avatar item

No code is needed: art files plus one entry in `api/data/avatar-catalog.json`.

## 1. Add the images to `web/avatar/img/`
All are 512 × 768 `.webp` on a transparent canvas, lined up with the body. `<key>` is the item's key, like `top-raincoat`.

| File | When |
|---|---|
| `<key>.webp` | Always. Gray if the item can be recolored. |
| `<key>-b.webp`, `<key>-c.webp` | If it has versions for Body 2 and Body 3 (`bodyVersions`). |
| `<key>-accent.webp` | If it has a second color zone (`"accent"` in `zones`). |
| `<key>-details.webp` (also `-b-details`, `-c-details`) | If `details` is true (parts that keep their own color). |
| `two-hand-sleeve-<sleeve>.webp` and `palm-up-sleeve-<sleeve>.webp` (with `-b`/`-c`, and the matching `-erase` files) | Only for a long-sleeved top or jacket with a **new** `sleeve` name. |

Reusing an existing `sleeve` name needs no sleeve files.

## 2. Add one entry to `items`
Copy a similar item and change it:

- `key` (unique, never change it later: purchases and saved avatars refer to it), `name`, `slot`
- `access`: `free`, `gift` (with `giftDay`), or `buy`
- for `buy`: `tier` and `price` (basic 20, standard 40, statement 75, special 120) and `rank`
  (0 Deckhand, 1 Able Sailor, 2 Bosun, 3 Navigator, 4 Quartermaster, 5 First Mate)
- `zones` (`["main"]`, `["main","accent"]`, or `[]` to keep its own colors), `palette` (`cloth` or `metal`), `details`
- `bodyVersions`, and for long sleeves `sleeve`; for something held, `hold` (`hang`, `two-hand`, or `palm-up`)
- `crop`: `[x, y, width, height]` of the item on the canvas, for its picture in the shop (not needed for earrings,
  necklaces, bracelets, and glasses, which are shown close up)

A new sleeve name also goes in `tintedSleeves` if it takes the item's color, and in `ownEraseSleeves` if it has its own
`<pose>-sleeve-<sleeve>-erase` file.

## 3. Check it
Run `scripts/test.sh`. The catalog test fails if an image is missing or a price doesn't match its tier.

Don't remove or rename an item that someone may own.
