# Product

## Register

product

## Users

Two primary personas, each on different surfaces of the same system:

- **Admin** (store owner / operations manager): works the admin dashboard across desktop, often during back-office hours. Primary jobs: maintain inventory accuracy, approve purchasing, configure stores and users, read reports. Context: multitasking, ambient office light, wants full visibility and an honest audit trail. Frustrated by stock discrepancies, manual reconciliation, and tools that hide "what actually happened."
- **Sales Rep**: works the POS surface, frequently on a tablet at the counter under bright retail lighting, often with a customer waiting. Primary job: complete a sale through a streamlined sales order workflow in under 60 seconds. The operator needs to identify products, manage order lines, verify amounts, and complete the transaction without unnecessary administrative complexity. Frustrated by slow checkout, products they can't find, and any UI that demands precision they don't have time for.

## Operational experiences

| Administration | Point of sale |
| --- | --- |
| Manage records, compare information, and trace decisions. | Keep the current sale moving and prevent mistakes. |
| Navigate between modules and complete detailed forms. | Find products, review order lines, and act on the total. |

The POS is a specialized operational experience for managing sales orders through a simplified workflow. It does not introduce an independent commercial model or replace approved business rules.

## Product Purpose

A web-based Sales Management System for retail stores (with future storehouse support) that unifies inventory tracking, point-of-sale operations, purchasing workflows, and reporting under one auditable platform. It exists because retail operators lose revenue to stock discrepancies, untracked sales, and manual reconciliation; success is stock discrepancy under 2%, a sale completed in under 60 seconds, a fully tracked purchase-to-reception cycle, and 100% of critical events recorded in the activity log. The product is a tool, not a marketing surface — design serves the operator getting the job done.

## Brand Personality

**Precise, fast, and calm.**

Sales Management is a professional and approachable commercial management system. Its interface communicates operational information clearly, supports confident decisions, and remains predictable under pressure.

Its identity comes from typography, proportion, spacing, color, and interaction consistency rather than decoration. The product should feel comfortable throughout a full working day without compromising operational precision.

Use plain English and neutral Spanish in user-facing text. Avoid regional slang and voseo. Tell operators what changed, what it means, and what they can do next. Prefer familiar words, but keep business terms when they carry a specific meaning.

## Anti-references

- **Cluttered legacy POS terminals.** Cramped 90s-style interfaces with tiny fonts, dense unstyled tables, no breathing room, and chrome competing with content. The POS surface must feel like a modern instrument, not a cash register emulator.
- **Generic SaaS dashboard chrome.** Indigo gradients, hero-metric templates, stock illustrations, marketing-style hero sections inside the app. This is not a marketing surface.
- **Over-designed consumer-app flourish.** Playful animations, large decorative illustrations, gradient hero blobs, lifestyle-app styling. A tool, not a vibe.

## Design Principles

1. **Clarity before decoration.** Data and status carry the interface. Decoration earns its place only when it improves scan speed or clarifies state — never as atmosphere.
2. **Speed is a feature.** The POS sale-in-under-60-seconds criterion is a design constraint, not just a perf target. Fewer steps, large hit targets, keyboard-first flows, no motion that delays the next action.
3. **Calm under pressure.** Retail lighting and a waiting customer raise the cost of every visual decision. High-contrast, motion-reduced defaults, readable at arm's length on a tablet. The interface stays quiet when the operator is busy.
4. **Trust through transparency.** Explain consequences before commitment. Make critical events and their outcomes visible and traceable. Never hide essential information behind a tooltip.
5. **One identity, two experiences.** Share typography, colors, and interaction conventions. Adapt layout, density, and motion to the work.
6. **Mobile from the beginning.** Plan for the narrowest useful workspace alongside the widest. Keep essential information and actions available in both.
7. **Consistency builds familiarity.** Use the same words and predictable behavior for equivalent actions across modules. Keep section order and terminology consistent across Create, Edit and Detail. Adapt Detail for reading. Repeat information only when it helps users make a decision, retain context or avoid a mistake.

## Accessibility & Inclusion

Reduced-motion is a first-class default, not a fallback: the POS runs on tablets in bright retail lighting where animated transitions cost the operator time and attention. Priorities:

- `prefers-reduced-motion` respected on every transition; POS-critical flows default to instant or crossfade only.
- High-contrast defaults readable under bright ambient light; body text meets WCAG 2.1 AA (4.5:1) in both light and dark themes.
- Maintain legibility in every interactive state, including focus and selection. Make amounts, quantities, and similar-looking identifiers easy to distinguish.
- Give every control an accessible name, a visible focus indicator, and an adequate target area. Support keyboard operation in both experiences and generous touch targets at the counter.
- Communicate business status in words. Color and icons reinforce the message.
- Reflow content without hiding essential actions or making text smaller to fit. See [the design system](DESIGN.md) for component and layout guidance.