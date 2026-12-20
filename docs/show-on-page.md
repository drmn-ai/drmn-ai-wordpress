# Showing things on the page

While a visitor talks to the assistant or chats with it, on WordPress or on the hosted server, the assistant can show them what it is talking about:

- scroll the page to a section,
- switch a tab or a toggle (for example, a set of sample businesses),
- open another page of the site. The page opens in the same tab, and the conversation carries on there (see below).

It does this with one tool, `show_on_page`. The tool lists only the targets on the visitor's current page, so the assistant can't point anywhere else.

## What the widget finds by itself

| Target | Id the assistant sees | What happens |
|---|---|---|
| A `section`, `article`, `h1`, `h2` or `h3` with an `id` and a heading | `#agents` | Scrolls to it |
| A link to a spot on the page (`href="#early"`) | `#early` | Scrolls to that spot |
| A tab (`role="tab"`), a button in a `role="tablist"`, or a button with `aria-pressed` in a `role="group"` with an `aria-label` | `tab:sample-businesses-boutique-hotel` | Scrolls to it and presses it |
| A link to another page on the same site | `/docs/wix` | Opens that page in the same tab |
| A link in the site's menu to another website | `link:before-after` | Shows a card the visitor taps; it opens in a new tab |

Hidden sections, tabs and spots (including ones set to `display: none`) are left out. Links in closed menus are kept, so a guide in a dropdown can still be shown. Links found this way go to the assistant without their query string. Links to other websites are offered only from the site's own menus (`nav`, `header`, or `role="navigation"`), named after the link with the other site's name added, such as `link:before-after` for "Before/After (on facebook.com)". Those show as a card the visitor taps, and open in a new tab, because a browser only opens another site on a tap and the conversation can't follow there. Other links to other websites, non-https links, script links and downloads are never offered. The widget never presses a link, a field, or a button that belongs to a form, even one you name yourself; it scrolls to it instead. The list stops at 40 targets.

With reduced motion turned on, the page jumps instead of scrolling smoothly.

## Moving to another page

When the assistant opens another page of the site, it opens in the same tab, so the visitor never ends up with two conversations:

- In chat, the page opens a moment after the reply shows.
- On a call, it opens once the assistant has finished the sentence it says about the page (at most 10 seconds after it decided).

The next page picks up the conversation: the panel opens again with the earlier messages, and the chat goes on with what was said. A call picks up too, and the assistant is told what was said so far. Browsers only let a page play sound after the visitor has tapped something on the site, so where the browser doesn't allow it yet, the panel shows a **Continue the call** button instead.

Links to the site's own pages in the assistant's replies also open in the same tab, and the conversation comes along the same way. Links to other sites open in a new tab.

The conversation is kept in the browser's session storage for that tab only, for 30 minutes, under a key for this site, so two sites on one domain (say /a/ and /b/) never see each other's conversation. Nothing extra is sent to the server. Closing the tab drops it. When Back or Forward brings a page back from the browser's cache, it shows the newest conversation instead of the one it had. Closing the panel before a page opens cancels it. The next page needs the widget too; a page without it simply opens.

## Naming your own targets

Add `data-doorman-show` to any element, with a short name. `data-doorman-describe` says what it is, in a few words the assistant reads:

```html
<section id="pricing" data-doorman-show="pricing" data-doorman-describe="Plans and prices">…</section>
<a href="/docs/wix" data-doorman-show="wix-guide" data-doorman-describe="How to install on Wix">Wix</a>
<button data-doorman-show="annual" data-doorman-describe="Switch prices to yearly billing">Yearly</button>
```

Your own targets come first in the list. To offer only those, add:

```html
<meta name="doorman-actions" content="declared">
```

To turn it off on a page, use `content="off"`.

## Doing it your own way

Before it scrolls, presses or shows a link, the widget sends a `doorman:action` event on `window`. Cancel it to handle the target yourself:

```js
window.addEventListener( 'doorman:action', ( event ) => {
	const { id, kind, label, url } = event.detail; // kind is scroll, click or open
	if ( id === 'pricing' ) {
		event.preventDefault();
		openPricingDrawer();
	}
} );
```

## Limits

- Voice works with xAI, OpenAI, Gemini, and Deepgram, on WordPress and on the hosted server.
- In text chat, the assistant can show up to three targets with a reply, on WordPress and on the hosted server.
- The usual voice limits still apply.
