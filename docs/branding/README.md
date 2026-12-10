# LibreBooking Branding

Source artwork for the LibreBooking logo and icon. The design is by Jack
Muskens; the SVG files were created with the help of labmecanicatec, lucs7
and belcirelk.

The SVG files are the sources. The PNG files are rendered from them, for
places that cannot use SVG.

## Files

### Logo (icon and wordmark)

- `librebooking.svg` - the calendar icon next to the "LibreBooking"
  wordmark (253x75). The wordmark is outlined, so it needs no font. The
  project `README.md` displays this file.
- `librebooking.png` - PNG render of `librebooking.svg` (2024x600,
  transparent background).

### Icon only

- `librebooking-logo.svg` - the calendar icon without the wordmark (62x75).
  Use it where the full logo is too wide, such as avatars and small square
  spaces.
- `librebooking-logo.png` - PNG render of `librebooking-logo.svg` (496x600,
  transparent background).
- `favicon.svg` - the same calendar icon as originally exported at 123x150.
  It is the source for the application's favicon.

### Social card

- `librebooking-social-card.svg` - the logo and the tagline "Open-source
  resource scheduling and booking" on a white 1280x640 canvas, the size
  GitHub recommends for a repository social preview. The tagline is live
  text in the Montserrat font, so this file only renders as intended where
  Montserrat is installed.
- `librebooking-social-card.png` - PNG render of the social card
  (1280x640). Upload this file as the social preview image.

## Colors

| Color     | Use                                                   |
| --------- | ----------------------------------------------------- |
| `#2B6B6B` | Calendar frame, "Libre", start of the swoosh gradient |
| `#68B0A4` | Calendar day squares, "Booking"                       |
| `#4A988B` | Middle of the swoosh gradient                         |
| `#7CC6BA` | End of the swoosh gradient                            |

## Files Used by the Application

The application does not load anything from this directory. It ships its
own copies:

- `Web/img/librebooking.svg` - the default logo, with CSS classes added so
  that it follows the theme color.
- `Web/favicon.svg`, `Web/favicon.png` and `Web/favicon.ico` - the default
  favicon. The shapes in the SVG have the same CSS classes as the logo.
- `Web/img/favicons/` - one copy of `Web/favicon.svg` for each theme, the
  default theme included, in the theme color. These files are generated; do
  not edit them. The application links `Web/favicon.svg` itself only when
  the configured theme has no copy.

When the artwork changes, update those copies as well. After changing
`Web/favicon.svg` or a theme color in `Web/css/librebooking.css`, run
`composer favicons:generate` and commit the result.

## Regenerating the PNG Files

Render each PNG again after changing its SVG. The logo and icon PNGs are
rendered at a height of 600 pixels (8 times the SVG size) with a
transparent background. The social card is rendered at its own size.

Either of the tools below can do this. Run the commands from this
directory.

| Tool           | Fedora package   | Ubuntu package |
| -------------- | ---------------- | -------------- |
| `rsvg-convert` | `librsvg2-tools` | `librsvg2-bin` |
| ImageMagick    | `ImageMagick`    | `imagemagick`  |

```bash
# Fedora
sudo dnf install librsvg2-tools ImageMagick

# Ubuntu
sudo apt install librsvg2-bin imagemagick
```

The social card needs the Montserrat font installed, whichever tool is
used. Without it the tagline is drawn in a fallback font.

### rsvg-convert

```bash
rsvg-convert --height 600 librebooking.svg --output librebooking.png
rsvg-convert --height 600 librebooking-logo.svg \
    --output librebooking-logo.png
rsvg-convert librebooking-social-card.svg \
    --output librebooking-social-card.png
```

### ImageMagick

```bash
magick -background none -density 768 librebooking.svg \
    -resize x600 -depth 8 librebooking.png
magick -background none -density 768 librebooking-logo.svg \
    -resize x600 -depth 8 librebooking-logo.png
magick -background none -density 96 librebooking-social-card.svg \
    -resize 1280x640 -depth 8 librebooking-social-card.png
```

- `-background none` keeps the background transparent. It must come before
  the SVG file name.
- `-density` sets the resolution the SVG is drawn at, and must also come
  before the SVG file name. 96 draws the SVG at its own size, so 768 draws
  it 8 times larger. Drawing at the final size keeps the edges sharp;
  `-resize` then only corrects any rounding in the size.
- `-depth 8` writes 8 bits per channel. Without it ImageMagick can write
  16 bits, which doubles the file size for no visible gain.
- ImageMagick 6 has no `magick` command. Use `convert` in its place, with
  the same arguments.
