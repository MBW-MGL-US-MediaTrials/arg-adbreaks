# DEC-20261124T154610Z-iron-staircase: Use Redis for sessions and cache

- Status: Accepted
- Date: 2026-11-24
- Decision owner: Jonathan Jusczyk

## Context

During recruitment, session and cache writes compete with playback
events for SQLite's write lock. SQLite remains useful for a simple
study database, and playback events still need to be recorded there.

## Options considered

- **SQLite only:** WAL and a busy timeout reduce write failures but
  session and cache writes still compete with playback events.
- **Redis for sessions and cache:** moves those writes out of SQLite
  without changing study-data storage or queue infrastructure.

## Decision

Default new setups to Redis for sessions and cache. Keep SQLite for
study data and keep the database queue. Use the SQLite changes in #87
for the writes that remain.

## Consequences

Redis becomes a runtime dependency for the default setup. On shared
hosts, use separate Redis databases for each deployment's sessions and
cache. Schedule live cutovers to preserve unexpired sessions. Verify
session continuity and playback-event saves and monitor SQLite lock
errors after cutover.
