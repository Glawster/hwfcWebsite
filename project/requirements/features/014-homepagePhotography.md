# 014: Homepage photography

## Status

InProgress

## Outcome

As a prospective club member, I need to see authentic photographs of Hillsborough walking football on the homepage so that the club feels welcoming and I can recognise the activities on offer.

## Context

The club supplied six photographs on 2026-12-16 and requested a more visual front page while retaining the existing style and preserving Hillsborough players. During preview review, the club requested privacy-preserving cartoon replacements for the two non-HWFC players in purple kit, and revised photograph framing.

## Scope

- Select suitable club photographs showing women's football, men's football, friendship and club life.
- Integrate the photos into the existing homepage news and club sections.
- Preserve the shared shell, club colours, existing information and navigation.

## Out of scope

- Retouching or altering Hillsborough players, or altering other original club photographs; replacing other pages or deploying to production.

## Acceptance criteria

1. The women's recruitment story remains first and uses an authentic action photograph with the two purple-kit opponents replaced by anonymous cartoon figures of similar stance and size; Hillsborough players remain photographic.
2. The homepage features relevant women's and men's team, friendship and community photographs; every published photograph has descriptive alternative text.
3. Except for the approved opponent illustration in the action image, the selected source files are unaltered. The news and club-life photos use smaller responsive framing; the Over-65s photo is cropped vertically and positioned to the left of its text on desktop. The team photos fill their respective equal-width panels and share the same responsive aspect ratio and displayed height, without letterboxing.
4. Layout stays within the shared responsive shell on desktop and mobile, with existing links and content retained.
5. Images below the first story load lazily and declare their intrinsic dimensions.

## Dependencies and decisions

- Existing homepage, shared stylesheet and user-supplied photos. No new runtime dependency.
- Confirm the club has permission to publish each photograph before production deployment.

## Verification

- Run `python3 tests/test_homepagePhotography.py`.
- Run PHP syntax checks and inspect the rendered page on staging at 1280, 820 and 375 px, including image framing, links and overflow.

## Change history

- 2026-12-16: created — club homepage photography request.
- 2026-12-16: refined after preview review — anonymised opponents and revised layout; full-width, equal-height team photos.
