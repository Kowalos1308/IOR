# IOR Radiology Courses for WooCommerce

Wtyczka WordPress dla szkoleń wideo z matematyki dla inspektorów ochrony radiologicznej.

## Funkcje
- Kursy, moduły i filmy jako osobne typy treści (CPT).
- Linki kursów i modułów w formacie `/kurs/nazwa-elementu`.
- Ochrona treści wideo (wymagane logowanie + aktywny zakup).
- Zakup dostępu do pełnego kursu albo pojedynczego modułu przez WooCommerce.
- Czasowy dostęp (np. miesiąc, rok) automatycznie nadawany po opłaceniu zamówienia.
- Panel admina z listą aktywnych subskrypcji użytkowników.
- Sekcja „Subskrypcje kursów” na koncie klienta WooCommerce.
- Pola SEO per kurs/moduł/film (title, description, noindex) + schema.org JSON-LD.
- Shortcode i blok dynamiczny do prezentacji kursów na stronie głównej:
  - `[ior_courses_grid]`
  - blok `ior/courses-grid`

## Instalacja
1. Wgraj katalog pluginu do `wp-content/plugins/`.
2. Aktywuj plugin w WordPressie.
3. Wejdź w **Ustawienia > Bezpośrednie odnośniki** i kliknij „Zapisz” (odświeżenie rewrite rules).
4. Dodaj kursy, moduły i filmy w panelu administracyjnym.
5. W produktach WooCommerce ustaw:
   - `Dostęp IOR`
   - `Element kursu`
   - `Okres dostępu` + jednostkę.

## SEO
Dla każdej podstrony kursu/modułu/filmu można ustawić własny meta title i description.

## Uwaga dot. ochrony treści
Technicznie nie da się w 100% zablokować nagrywania ekranu po stronie użytkownika. Wtyczka ogranicza pobieranie i pokazuje ostrzeżenia + watermark, ale nie zastępuje DRM klasy enterprise.
