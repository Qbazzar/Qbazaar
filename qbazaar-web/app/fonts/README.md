# Fonts

The Google Fonts files of Poppins, Noto Kufi Arabic, Montserrat, Story Script, Dancing Script, Acme and Geist Mono (latin subset, or the Arabic blocks only for Noto Kufi Arabic), loaded by `index.ts` (Noto Kufi Arabic by `arabic.ts`, see below). Each family is licensed under the [SIL Open Font License 1.1](https://openfontlicense.org); the copyright notice is inside each file.

To add a weight, download the subset file Google Fonts serves for it (`fonts.googleapis.com/css2?family=...`), name it `family-subset-weight.woff2` and add it to the family's `src` in `index.ts`.

Noto Kufi Arabic is the variable font (wght 100-900) from the notofonts/arabic release NotoKufiArabic-v2.110, subset with `pyftsubset` to U+0600-06FF, U+0750-077F, U+08A0-08FF, U+FB50-FDFF, U+FE70-FEFF, space, no-break space, U+200C-200F, U+2010-2011, U+060C, U+061B and U+061F, all layout features kept (`--layout-features=*`), no Latin letters or ASCII digits so those fall through to Poppins. Its cmap holds U+0020, U+00A0, U+0600-06FF, U+0750-077F, U+08A0-08FF, U+200C-200F, U+FB50-FDFF (in part) and U+FE70-FEFF (in part); the release has no U+2010-2011.

It is not loaded here but by `arabic.ts`, from `public/fonts/noto-kufi-arabic-variable.<sha256 prefix>.woff2` with its licence `OFL-NotoKufiArabic.txt` beside it, so the root layout can preload it on Arabic pages only (next/font preloads per layout, which put 110 KB on every English page). Its `unicode-range` lists the code points above, without the two spaces on English pages, so English pages fetch it only for Arabic text. A new file gets a new name: `lib/fonts.test.ts` checks the prefix.
