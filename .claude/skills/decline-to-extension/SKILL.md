---
name: decline-to-extension
description: Closes a CMB2 feature pull request that belongs in an extension plugin or the Snippet Library instead of core, with a tested starting point the contributor can take over.
when_to_use: |
  Use when a CMB2 PR or issue adds new functionality (a field type, field
  argument, box property, setting) rather than fixing a bug, to decide whether
  core is the right place and to write the reply when it isn't. Phrases like
  "decline this PR", "this should be an extension", "say no to #N", "point them
  to the snippet library", "do we want this in core?".
argument-hint: "[pr-number-or-url]"
---

# Decline to an extension

The contributor should leave with a clear no, the reason, and working code they
can own.

Model: [#1571](https://github.com/CMB2/CMB2/pull/1571), closed 2026-10-13.

## 1. Decide before reviewing the code

Settle whether the feature belongs in core **before** any line-by-line review.
#1571 went through two review rounds and was then declined.

It belongs outside core when most of these hold:

- Existing hooks, a custom field type or a `render_class` can already do it.
- Few people have asked. Count the requests on the linked issue and its duplicates.
- It serves a niche, or makes a promise core can't fully keep.
- It gives developers a second way to do something they can do now.

It may belong in core when no hook can reach it (adding the missing **hook** is
often the right core change), or when many separate people have asked.

Bring JT a recommendation with the reasons. **The decision to decline is JT's.**

## 2. Prove the alternative

Never tell a contributor "the hooks can do this" from reading alone.

1. Write the smallest version that works outside core. Keep the PR's own API
   where possible: unknown field arguments reach the hooks, so a plugin can
   support the same `'my_arg' => true`.
2. Test it against current `develop` through the real path (`save_fields()`,
   `show_form()`), on every object type it claims to support. Use values with
   quotes and backslashes: save hooks receive slashed values.
3. Record what you tested and what you didn't. Both go in the reply.

If it can't be done without a core change, stop and tell JT. The reason for
declining no longer holds.

Pick where it should live:

| Home | When |
|---|---|
| **Extension plugin**, owned by the contributor | Has its own settings, UI or notices, or people would install it as is |
| **[CMB2 Snippet Library](https://github.com/CMB2/CMB2-Snippet-Library)**, by PR | Short code that people copy and adapt |

Check that the target accepts what you're asking for, e.g. that the repo isn't archived.

## 3. Write the reply

Load `plain-github-writing`. Keep the visible part short enough to read in a
minute, with the code in one `<details>`. In this order:

1. **Thanks and the decision**, in the first two sentences. No "maybe later".
2. **Why not core**, in two or three bullets specific to this feature.
3. **The starting point**: what the code does, what was tested, what wasn't.
4. **Bugs found in their PR** that would follow the code to its new home.
5. **The invitation**: one concrete next step, and that saying no is fine. For
   a plugin, that is publishing it and opening a PR to add it to the extension
   list in `README.md`. For a snippet, it is a PR to the Snippet Library.
6. **Next time**: link "Try an extension first" in `CONTRIBUTING.md`, and ask them
   to open an issue before writing a feature.
7. **What happens to the issue.** Leave it open until the plugin or snippet
   exists, then link that and close it.

Follow the repo's agent sign-off (CLAUDE.md, "Reviewing Pull Requests").
State facts about the feature; leave out judgments about the contributor. If an
earlier review asked for changes on this PR, say plainly that the answer should
have come before that work.

## 4. Post, after JT approves the text

```bash
gh pr comment <N> -R CMB2/CMB2 --body-file <file>
gh pr close <N> -R CMB2/CMB2
gh issue comment <issue> -R CMB2/CMB2 --body-file <file>   # short: link the PR comment, say core won't add it
```

Then add a bead to check back in about a month. If nobody has published it, ask
JT whether to publish the tested code and close the issue.
