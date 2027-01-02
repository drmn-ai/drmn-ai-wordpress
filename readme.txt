=== drmn.ai ===
Contributors: arnaudbud
Tags: chatbot, voice, woocommerce, ai agents, customer support
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Answer questions from your pages and products by chat or voice. Help visitors and their personal AI agents with WooCommerce orders and requests.

== Description ==

“Do you offer gift wrapping?” “Can I pick up my order today?” Give your assistant a name, choose the pages it can use and add details such as pickup hours. Visitors can type, talk or send their personal AI agent to ask for them.

* Answer questions using your pages, product catalog and business facts.
* Let customers check their own WooCommerce orders with permission.
* Take requests in your WordPress Inbox or book appointments with Google Calendar.
* Check integrations and get alerts if your AI provider stops responding.

**What does it cost?**

The plugin is free. Chat, voice and local settings work without a drmn.ai account. You supply WordPress hosting and a chat provider API key. AI, voice and other services can charge for usage, including tests. See [pricing](https://drmn.ai/pricing).

**Try changes before visitors see them**

In Playground, test conversations and voice or compare two chat models using your provider. Only Mystery shopper and the optional connected preview require a free drmn.ai account.

== Installation ==

Already using Doorman.ai? Back up your database first. Deactivate the old copy and leave it installed. Its Delete action can erase shared settings, keys and Inbox records even after you activate drmn.ai. Once you have checked the new copy, ask your host to remove only the inactive plugin files.

1. Install and activate drmn.ai under Plugins.
2. Open Settings → drmn.ai → Models. Choose a provider, enter its API key or configure the key in wp-config.php, and save. Status tests the connection.
3. Add a greeting in Chat widget and business facts in Knowledge. Save and try the chat button on a public page.
4. Enable voice, requests or integrations only if you need them. Review your visitor notice in Data & privacy first.

Use HTTPS for the Playground, voice and personal agents. Agents also need pretty permalinks and PHP OpenSSL. Upgrading from Open Concierge? Back up first. Activate drmn.ai, deactivate Open Concierge, then check the migrated settings and conversations before removing the old plugin.

If you manage site settings, use drmn.ai in the sidebar or toolbar for Playground, Inbox and Data & privacy.

[Setup guide](https://drmn.ai/docs/wordpress)

== Frequently Asked Questions ==

= Where do visitor messages go? =

WordPress stores local records in your site database. Use Data & privacy to export or delete records. AI providers receive messages to answer questions. Email and connected services can keep separate copies. See [where your data goes](https://drmn.ai/docs/data).

= Can I test a draft without changing my site? =

In Overview, open the preview. Keep WordPress open, sign in and check the site address. Edit House rules or Knowledge. Try fictional questions in Playground.

Choose Review → Send draft to WordPress, then Apply draft to form. Only Save Changes in WordPress publishes edits.

= What does Mystery shopper do? =

Sign in separately, match the code and approve within ten minutes. Pick a visitor and goal. Your provider runs a two-question visit and report in five AI steps. Retries can cost extra.

= Can a personal agent see my customers' orders? =

Only with the customer's approval. The customer signs in on your site, sees the agent and permissions requested and can refuse or disconnect later. Account access covers name and email. Order access is read-only and limited to that customer's orders. Guest order lookup is a separate opt-in requiring the order number and billing email.

= Can I switch from the GitHub version? =

Back up your site first. Deactivate the GitHub copy and move its folder outside wp-content/plugins. Then install the WordPress.org copy and check Settings and Inbox. The two builds share data. Using Delete in WordPress erases settings and requests.

== Screenshots ==

1. See how a visitor asks about gift wrapping in the chat widget.
2. See open requests, usage and provider status in Overview.
3. Choose the provider and model for text chat.
4. Check available integrations and see what needs setup.
5. See how to connect Mystery shopper and where your data goes.

== External services ==

= Chat, voice and connection checks =

Saving a key enables calls to the selected service. Chat sends the conversation, instructions, relevant page content and tool results. Customer-approved account or order details can be included. A custom endpoint receives the same chat data under its own terms. Check the destination before saving a key.

Settings can send a short test question when a key is configured. Checks repeat on request and hourly during an outage. Supported model and voice lists refresh after a key change, on request and daily. Play sends a sample sentence to the voice provider and caches the result for a week. These calls may incur fees.

When a visitor starts voice, WordPress requests a short-lived credential or call URL. The browser sends audio directly to the voice service. Providers can receive instructions, tools and site context. Switching between typing and talking can share recent messages and transcripts across both providers. Vapi receives the greeting, model, voice and duration when WordPress creates a web call. Its key check reads the assistant list without placing a call.

Select only the services you want. Review the applicable terms and privacy information.

* xAI (default chat and voice) — [terms](https://spacexsi.com/legal/terms-of-service-enterprise) and [data processing](https://spacexsi.com/legal/data-processing-addendum).
* OpenAI (chat and voice) — [terms](https://openai.com/policies/services-agreement/) and [privacy](https://openai.com/policies/privacy-policy/).
* Google Gemini (chat and voice) — [terms](https://ai.google.dev/gemini-api/terms) and [privacy](https://policies.google.com/privacy).
* Anthropic Claude (chat) — [terms](https://www.anthropic.com/legal/commercial-terms) and [privacy](https://privacy.anthropic.com/).
* Meta Muse (chat) — [terms](https://dev.meta.ai/legal/terms-of-service) and [privacy](https://www.facebook.com/privacy/policy/).
* Deepgram (voice) — [terms](https://deepgram.com/terms) and [privacy](https://deepgram.com/privacy).
* Vapi (voice) — [terms](https://vapi.ai/terms-of-service) and [privacy](https://vapi.ai/privacy).

= Optional drmn.ai services and sign-in providers =

The [connected preview](https://app.drmn.ai/connect) opens only when requested. Signing in alone grants no site access. For up to 30 minutes the two tabs share the site name and address, selected settings, instructions, facts, model, integration status, open request count, daily limits, usage totals and draft questions and replies. WordPress sends tests to your AI provider. API keys and visitor records stay out of the preview. End session disconnects the tabs. A saved shortcut keeps the public site address in that browser until you choose Forget.

[Mystery shopper](https://app.drmn.ai/wordpress) retrieves profile instructions when you start a visit. WordPress sends a random credential to check the connection, fetch profiles or disconnect. The service stores an account identifier, connection fingerprint, creation time, last profile access and confirmation status. It receives no AI keys, visitor messages, goals or reports. Visits expire locally after 15 minutes. Save or clear the report in WordPress. Disconnect before uninstalling to revoke access.

Sign in with GitHub or, when available, Google. drmn.ai saves your sign-in identity, profile, verified email when shared, preferences, sessions and recent sign-in, connection and Playground activity dates. It processes routine network metadata such as IP addresses. Manage links, export your profile or delete your account under [My account](https://app.drmn.ai/account). Google terms and privacy are linked below. See [drmn.ai service details](https://drmn.ai/docs/wordpress#admin), [fees](https://drmn.ai/pricing), [privacy](https://drmn.ai/docs/data#wordpress-admin), [GitHub terms](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service) and [GitHub privacy](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).

= Other connections =

WordPress retrieves a visiting personal agent's public identity and keys from its host to verify requests. If you enable team requests, WordPress keeps the latest 50 forms and attempts email delivery. Confirmed leads can go to configured email, form integrations or an HTTPS webhook with contact details, summary and page. Deleting a local record does not delete external copies.

Google Calendar is optional. After you connect via Google OAuth, WordPress checks busy times and sends the visitor's name, email and booking details to Google after confirmation to add the event and invite them. See [Google terms](https://policies.google.com/terms) and [privacy](https://policies.google.com/privacy).

To look for a new version of this plugin, the site asks https://api.github.com/repos/drmn-ai/drmn-ai-wordpress/releases/latest and, when you update, downloads doorman-ai.zip from that GitHub release. The request sends the plugin version and your site address in the User-Agent. It does not send API keys, visitor conversations, or account data. See https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement for GitHub's privacy statement.

== Changelog ==

= 0.4.0 =
* Prepared the drmn.ai directory package with WordPress.org updates.
* Added Vapi as an optional voice provider.
* Moved settings scripts and styles into local assets and switched personal-agent verification to PHP OpenSSL.
* Clarified optional connections, provider checks and where data goes.

See changelog.txt for previous releases.

== Upgrade Notice ==

= 0.4.0 =
Personal agents now require PHP OpenSSL. Before upgrading, check that your host enables it. Chat and voice do not require a drmn.ai account.
