# RFC: Validate uploaded images and enforce size limits

> **Status as of 2026-12-03: IMPLEMENTED.**
> `createJsonPost.php` now caps and strictly decodes the payload, requires a
> real PNG or JPEG via `getimagesizefromstring`, writes the file only after
> validation, and rejects oversized uploads before the status.txt lock. The
> client also switched to sending JPEG file parts: the host's ModSecurity
> answers 406 to a high-entropy base64 data URL carried in a POST field, so
> that shape is no longer used. Kept below for the original proposal.

## Problem
`php/createJsonPost.php` accepts an unbounded, unvalidated base64 image and
writes it to disk **before** any validation:

```php
$img = str_replace('data:image/png;base64,', '', $img);
$fileData = base64_decode($img);                 // non-strict: junk decodes to junk
file_put_contents($location, $fileData);         // written before it is ever checked
$image = imagecreatefrompng("../posts/post$id.png"); // false on non-PNG
imagejpeg($image, "../posts/smallPost$id.jpg", 15);   // throws on false
```

- No size cap: a large POST is a cheap disk-fill.
- `base64_decode` is non-strict, so arbitrary bytes are written into the
  publicly served `../posts/` directory under a `.png` name.
- When the data is not a valid PNG, `imagecreatefrompng` returns `false`,
  `imagejpeg(false, …)` throws, the `catch` swallows it, a junk `.png` is left
  behind, and `posts.json` is never updated — so the next post reuses the id
  and silently overwrites it.

## Impact
Disk exhaustion, orphaned/garbage files in the web root, and failed posts that
quietly corrupt the post id sequence.

## Proposed fix
- Cap `strlen($_POST['image'])` (e.g. reject > ~8 MB).
- Decode strictly (`base64_decode($img, true)`) and verify with
  `getimagesize()` / `finfo` before writing.
- Re-encode through GD (`imagecreatefromstring` → `imagepng` /
  `imagejpeg`) so EXIF/payloads are stripped, and only write the file **after**
  validation succeeds.

## References
- `php/createJsonPost.php:73-103`, `php/createJsonPost.php:162` (empty error response)
