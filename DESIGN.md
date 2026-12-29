# Design

State: direction only, 26 December 2026. Values will live once in `frontend/tokens.json` from phase 2; this page explains use and never repeats them.

- **Feel:** warm, generous, quick. The food is the loudest thing on the page.
- **Own look:** a bold offer-first home page and photo cards with "+" are common patterns in food ordering. No logo, color set, photo, icon or wording is taken from another company.
- **Colors:** a golden rice tone as brand, a deep warm dark for text, one strong color used only for "order" actions. Red only for problems. State is always written in words too. Contrast at least 4.5:1, checked over photos.
- **Type:** one self-hosted open-licence family with French accents; big prices, short lines.
- **Parts:** header with address and phone, offer band, category bar, dish card, dish dialog, choice group, cart drawer, slot picker, notice, order stage, sticky order button. Reuse before adding.
- **States for every part:** normal, pressed, loading, sold out, closed, empty, error, no connection.
- **Dish pop-out:** the photo grows out of its card into the dialog in about 0.3 seconds. Back, Escape and the close button end it. With reduced motion it only fades.
- **Phone first:** 360 px wide, one hand. Main action within thumb reach; targets at least 44 px. The sticky button never covers the cart total or a field.
- **Kitchen screen:** readable from 2 metres, large buttons, sound plus color plus words, wet-hand friendly, no swipe actions.
- **Language:** French is written first and often longer: test layouts with French. Price format 23,99 $ in French and $23.99 in English.
- **Target:** WCAG 2.2 AA.
