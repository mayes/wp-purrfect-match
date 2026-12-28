# Design

How Purrfect Match should look and feel, for anyone changing its styles or markup. `GLOSSARY.md` has the words, and `assets/css/purrfect-match.css` has the values.

## What it is for

A visitor should see a pet they like, and know how to apply, within a few seconds. The widget sits inside a rescue's own site, so it should look at home there.

## Principles

1. **Pets first.** Photos are the biggest and brightest thing on the page. Anything above the first photo has to earn its height, most of all on a phone.
2. **The rescue's brand, not ours.** The Brand color marks what to press, what is selected and the top edge. A faint tint of it may mark a state, such as a notice. It is never ornament.
3. **Decoration says something or goes.** An icon needs a job, such as naming a button or standing in for a missing photo. One paw in the banner is the only mark kept for its own sake.
4. **Plain words, close to what they are about.** Say what happened next to the thing it happened to.
5. **Quiet by default.** Things move only in answer to the visitor or while loading, and not at all when they ask for less motion.

## Building blocks

- **Surfaces:** warm off-white canvas, near-white cards and one thin line color. Text is near-black, never pure black. No gradients.
- **Type:** the system's own sans-serif stack. Weight and size make the order; small capitals are for field labels and the line above the title.
- **Shapes:** rounded rectangles. Full pills are for badges and the filters in use. No irregular blobs.
- **Shadow:** one soft shadow under things that sit above the canvas.
- **Sizes:** from `--pm-unit`, so a theme's root font size can't shrink them.
- **Buttons:** one filled Brand button per card or step. Everything else is outlined or a link.

## Always true

- Text and controls pass WCAG 2.2 AA with any Brand color. The plugin picks dark or light button text.
- Every control has a visible focus ring. The main buttons are at least 44px tall, and nothing to press is under 24px.
- Color is never the only sign.
- No sideways scrolling at 320px.
- Everything works in a narrow column on a wide screen: the widget follows its own width, not the window's.

## The settings screen

It belongs to WordPress first. The heading names the plugin and shows whether it is connected, then gets out of the way. The same principles apply: no glows or ornament. (The fade behind Save changes stays, because it shows the page goes on.)

## Checking a change

Look at `preview/public.php` at 320, 390 and 1280px, with a light, a dark and a yellow Brand color, and with a long pet name.
