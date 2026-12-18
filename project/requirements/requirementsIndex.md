# Requirements

Next available number: 016

| Req ID | Requirement | Description | Status | Agent Prompt | Architecture Decisions |
| --- | --- | --- | --- | --- | --- |
| 001 | [Member kit ordering](features/001-memberKitOrdering.md) | Allow HWFC members to order club kit and pay by bank transfer. | Completed | [Prompt](prompt/001-memberKitOrdering.md) | [001](../adr/001-privateKitOrderRecords.md) |
| 002 | [Kit order tracking](features/002-kitOrderTracking.md) | Track accepted kit orders through payment, supplier fulfilment, receipt and member handover, with copies of the emails sent. | InProgress | [Prompt](prompt/002-kitOrderTracking.md) | [002](../adr/002-kitOrderTrackingInOrderRecords.md) |
| 003 | [Admin authentication](features/003-adminAuthentication.md) | Protect the private `/admin/` area with per-administrator username and password sign-in. | InProgress | [Prompt](prompt/003-adminAuthentication.md) | [003](../adr/003-adminPasswordSignIn.md) |
| 004 | [Membership application and management](features/004-membershipApplicationAndManagement.md) | Accept membership applications, maintain the member register, support GDPR administration, issue Membership IDs. | InProgress | — | — |
| 005 | [Club privacy notice](features/005-clubPrivacyNotice.md) | Publish and maintain accessible club privacy information. | Completed | — | — |
| 006 | [Administration page](features/006-adminPage.md) | Provide the private administration dashboard that brings membership, kit and future club administration functions together. | InProgress | — | — |
| 007 | [Admin kit configuration management](features/007-adminKitConfigurationManagement.md) | Allow authenticated administrators to manage routine Club Shop settings, kit-manager email recipients and catalogue products from `/admin/`. | ToDo | — | — |
| 008 | [Admin kit window management](features/008-adminKitWindowManagement.md) | Allow an authenticated administrator to add, review and clear the optional kit-order window from `/admin/`. | ToDo | — | — |
| 009 | [Admin second factor](features/009-adminSecondFactor.md) | Add a second sign-in step after the password for administrators. | ToDo | — | Pending |
| 010 | [Remove membership and session financial tracking](features/010-removeFinancialTracking.md) | Stop recording membership payments and session income, delete the stored financial data with a backed-up command, and keep fee and bank details in member emails. | Completed | [Prompt](prompt/010-removeFinancialTracking.md) | — |
| 011 | [camelCase naming conversion](features/011-camelCaseNamingConversion.md) | Convert existing code, the member database schema and stored event names to the OMP Naming Standard, with a backed-up migration. | ToDo | — | — |
| 012 | [My Membership portal](features/012-myMembershipPortal.md) | Secure member sign-in, self-service and virtual membership card. | InProgress | [Prompt](prompt/012-myMembershipPortal.md) | [004](../adr/004-memberEmailSignIn.md) |
| 013 | [HWFC event calendar and approval](features/013-eventCalendar.md) | Independent HWFC calendar, event submissions and administrator approval. | ToDo | [Prompt](prompt/013-eventCalendar.md) | — |
| 014 | [Homepage photography](features/014-homepagePhotography.md) | Add authentic club photos to the responsive homepage without changing the people. | InProgress | [Prompt](prompt/014-homepagePhotography.md) | Not required |
| 015 | [Member contact records](features/015-memberContactRecords.md) | Create, complete, check and export records that start with only a name and telephone number. | InProgress | [Prompt](prompt/015-memberContactRecords.md) | Not required |

## Prompt index

<!-- OMP-PROMPT-INDEX-BEGIN -->
- [001-memberKitOrdering](prompt/001-memberKitOrdering.md)
- [002-kitOrderTracking](prompt/002-kitOrderTracking.md)
- [003-adminAuthentication](prompt/003-adminAuthentication.md)
- [010-removeFinancialTracking](prompt/010-removeFinancialTracking.md)
- [012-myMembershipPortal](prompt/012-myMembershipPortal.md)
- [013-eventCalendar](prompt/013-eventCalendar.md)
- [014-homepagePhotography](prompt/014-homepagePhotography.md)
- [015-memberContactRecords](prompt/015-memberContactRecords.md)
<!-- OMP-PROMPT-INDEX-END -->
