---
title: "Mail goes through Brevo's HTTP API with an API key, not through Brevo SMTP"
author: Byunjongwon
date: 2026-12-14
branch: feature/brevo-api-mail
cost: { minutes: 3, tokens: 178329 }
id: l-0296ccee
scope: repo
status: active
src: agent
touches:
  - public/themes/seoga/css/style.css
  - app/Controllers/Front/HomeController.php
  - app/Language/en/Site.php
  - app/Language/ko/Site.php
  - app/Views/themes/seoga/pages/home.php
  - tests/feature/SeogaThemeTest.php
  - app/Config/Routes.php
  - app/Controllers/Admin/SubscriberController.php
  - app/Models/AdminLogModel.php
  - app/Models/SubscriberModel.php
---

## Decided
The user corrected the earlier SMTP relay advice: Brevo mail is sent with an API key. The app calls Brevo's HTTP API when a key is configured and falls back to the framework mailer otherwise.

## Watch out
The sender address must be one verified in Brevo. A production app on the same server already holds a Brevo key under a different setting name.

In the code: App\Libraries\BrevoMailer, `brevo.apiKey` and `email.fromEmail` in `.env`; used by NewsletterMailer and the inquiry mail in PageController.
