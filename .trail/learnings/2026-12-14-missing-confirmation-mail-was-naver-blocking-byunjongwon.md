---
title: "Missing confirmation mail was Naver blocking the server's IP while the app saw the send as successful"
author: Byunjongwon
date: 2026-12-14
branch: claude/strange-gould-9d0d0f
cost: { minutes: 10, tokens: 113641 }
id: l-21e80ca9
scope: repo
status: active
src: agent
---

## Decided
Send app mail through an authenticated SMTP relay rather than the server's own mail service. Direct delivery from the server was refused by Naver (421, IP blocked), so messages sat deferred in the queue.

## Tried and ruled out
Guessed that the server had no mail program. Wrong: it has postfix, which accepts every message, so the app logs no failure.

## Watch out
With no mail settings in the environment file, a "sent" result only means the message was queued. Check the server mail log for real delivery.

In the code: NewsletterMailer uses Config\Email, filled from `email.*` in `.env`; delivery status is in `/var/log/mail.log`.
