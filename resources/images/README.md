# resources/images

Application images that are not part of the Ext theme. The Ext theme's own
sprites live under `ext/` and are copied into the build; nothing here comes from
the framework.

## login-hero.jpg

The photograph behind the sign-in hero panel. One is supplied, and replacing it
is a matter of overwriting the file — no code change.

It remains **optional**: remove it and the panel renders its gradient over
solid navy, which is a finished panel rather than a broken image. That is why
the rule layers gradient over colour over photograph, in that order.

Referenced from [`../css/stayio-theme.css`](../css/stayio-theme.css) as the
bottom layer of `.stayio-login-hero`:

    background-image:
        linear-gradient(to bottom,
            rgba(13,29,46,.82) 0%, rgba(13,29,46,.38) 26%,
            rgba(13,29,46,.34) 58%, rgba(13,29,46,.88) 100%),
        url('../images/login-hero.jpg');

No code change is needed to enable it — the rule already points here.

### What to supply

| | |
| --- | --- |
| Path | `resources/images/login-hero.jpg` (exact name, lowercase) |
| Size | 1600×1200 or larger; the panel is `flex: 1` with `min-width: 420px`, so on a wide screen it can occupy half the viewport |
| Aspect | Anything — it is `background-size: cover`, so it fills and crops rather than letterboxing |
| Weight | Keep under ~400 KB. It loads before sign-in, on every visit, and is not part of the JS bundle |

### Composition

A gradient sits **over** the image as a scrim, not a wash: roughly 82% at the
top and 88% at the bottom, easing to about 35% through the middle. The
photograph reads clearly in the centre and is darkened only where white text
has to sit on it.

This was previously a near-opaque 86–94% overlay, which was right while the
panel had no photograph and wrong the moment it did — it buried the image.

Pick something that survives that treatment:

- Keep the interest in the middle band, which is the part that stays bright.
- The brand mark sits top-left and the capability strip across the foot, both
  in white. Avoid anything bright or busy in those two strips — a white ceiling
  directly behind the wordmark is the one thing that costs legibility.
- `background-position: center`, so the centre survives cropping at narrow
  widths. Below 900px the hero is dropped entirely (see
  [`../../app/view/auth/Login.js`](../../app/view/auth/Login.js)).

### What is currently in place

Cropped from the design mockup supplied in October 2026: the reception shot,
taken from between the baked-in wordmark and the baked-in capability strip, so
neither is printed twice over the live text. 998×592, 96 KB.
