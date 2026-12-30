# Design

Values live once in `frontend/tokens.json`. The build turns them into CSS variables. This page explains their use and never repeats them.

- **Feel:** warm, generous, quick. The food is the loudest thing on the page.
- **One idea:** the plate. Every dish is a round plate that reaches over the edge of its panel: in the hero, on the cards, on the dish page. Everything around it stays quiet.
- **Colors:** `saffron` is the brand and fills large areas. `ink` is a dark brown for text and dark bands. `order` green belongs to one thing only: the button that moves an order forward. `problem` red is only for problems, always with words. `rice` is the pale card color.
- **Type:** Gabarito, one family with French accents, served by us. Very large headings, big prices, short lines. No capitals for labels.
- **Parts:** header, category bar, dish card, dish window, choice group, cart drawer, time picker, notice, order stage, sticky order button. Use one of these before adding another.
- **A category with one dish** gets the whole row, with a larger plate.
- **States for every part:** normal, pressed, loading, sold out, closed, empty, error, no connection.
- **Movement:** only as an answer to a tap. The dish picture grows into its window in about 0.3 seconds. With reduced motion it fades.
- **Phone first:** 360 px wide, one hand, targets of at least 44 px. The sticky button never covers a total or a field.
- **Panel for the owner and staff:** same type and colors, white background, no plates. One column of forms, a list with round photos, a menu on the left that folds on a phone. Dark `ink` buttons save (`button-main`), green stays for the button that moves an order forward, red text only for deleting, always with a question first. Words name what the person knows: "Marquer épuisé", not "stock status".
- **One colour per role:** `ink` for the owner, `role-manager`, `role-staff`, `role-kitchen`, and `saffron-soft` for customers, always together with the name of the role in words. It fills the top of the panel, marks the heading and the present menu line, and is the band with name and email on the account pages. The browser title names the role too. The page for the sign-in code has the brand look (`login.css`).
- **Order steps:** a line of points. Done is filled, the present step is bold, times beside it.
- **Kitchen screen:** readable from two metres, large buttons, sound plus color plus words, no swiping.
- **Language:** French is written first and is often longer, so layouts are tested in French. 23,99 $ in French, $23.99 in English.
- **Pictures:** made with AI, one light, one plate, one background, so they look like one kitchen. No people's faces, no brands, no pork, no alcohol. The recipe for each picture is in `content/pictures.json`.
- **Target:** WCAG 2.2 AA.
