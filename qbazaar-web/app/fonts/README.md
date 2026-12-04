# Fonts

The Google Fonts files of Poppins, Noto Kufi Arabic, Montserrat, Story Script, Dancing Script, Acme and Geist Mono (latin subset, or the Arabic blocks only for Noto Kufi Arabic), loaded by `index.ts`. Each family is licensed under the [SIL Open Font License 1.1](https://openfontlicense.org); the copyright notice is inside each file.

To add a weight, download the subset file Google Fonts serves for it (`fonts.googleapis.com/css2?family=...`), name it `family-subset-weight.woff2` and add it to the family's `src` in `index.ts`.

Noto Kufi Arabic is the variable font from the notofonts/arabic release NotoKufiArabic-v2.110 (wght 100-900), cut to what the site uses (60 KB instead of 110 KB). Its licence is `OFL-NotoKufiArabic.txt`. To rebuild it from the release file with fontTools:

```sh
# 1. Keep the weight axis at 400-700. 400 and 700 are masters of the release, so every weight in between
#    draws the same outlines and advances as before (checked at 400, 500, 600 and 700: under half a font
#    unit apart). No Arabic text asks for less than 400 or more than 700: Arabic headings are 700
#    (globals.css) and every visible heading that can hold an Arabic ad title sets 500 or 600.
fonttools varLib.instancer NotoKufiArabic.ttf wght=400:700 -o step1.ttf
# 2. The instancer recomputes OS/2 xAvgCharWidth; put back the release's value so the fallback metrics stay.
python -c "from fontTools.ttLib import TTFont; f = TTFont('step1.ttf'); f['OS/2'].xAvgCharWidth = TTFont('NotoKufiArabic.ttf')['OS/2'].xAvgCharWidth; f.save('step2.ttf')"
# 3. Keep the Arabic blocks Qatar's Arabic is written in, with every layout feature.
pyftsubset step2.ttf --flavor=woff2 --layout-features='*' --output-file=noto-kufi-arabic-variable.woff2 --unicodes=U+0020,U+00A0,U+0600-06FF,U+200C-200F,U+FB50-FDFF,U+FE70-FEFF
```

On English pages headings default to 800 (globals.css), which this file no longer reaches: Arabic text in a heading without its own weight would render at 700. None does (checked in #340): every heading that can hold Arabic user text, the ad, seller, company, saved-search and category titles on cards, listings, the ad page, profiles, orders and the post-ad preview, sets the 500 or 600 of its design element, and nothing uses the 800 utilities (`.text-display`, `.text-h1`, `.text-h2`). A new heading for user text needs its own weight.

The code points are space, no-break space, Arabic (U+0600-06FF, with its comma, semicolon, question mark and Arabic-Indic digits), the zero-width joiners and direction marks (U+200C-200F) and the two presentation-form blocks (U+FB50-FDFF, U+FE70-FEFF). Arabic Supplement (U+0750-077F) and Extended-A (U+08A0-08FF), letters for African and Quranic writing that the earlier file kept, are left out and fall through to the system font. `index.ts` declares the same blocks as the face's `unicode-range`. No Latin letters or ASCII digits are in it, so those fall through to Poppins.

`lib/font-files.test.ts` reads the shipped file itself on every test run: it must stay under 64 KB, its `wght` axis must be the `400 700` that `index.ts` declares, it must map the core Arabic letters, punctuation and digits, and it must map no code point outside the declared `unicode-range`.
