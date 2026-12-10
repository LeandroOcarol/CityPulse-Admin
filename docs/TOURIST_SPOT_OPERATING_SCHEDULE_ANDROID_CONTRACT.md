# Tourist Spot Operating Schedule Contract

This contract is for Android clients reading Supabase directly. The Laravel
runtime is not assumed to be the source of tourist spot data.

## Supabase table

Table: `public.tourist_spot_operating_hours`

| Column | PostgreSQL type | Semantics |
|---|---|---|
| `tourist_id` | `bigint` | Foreign key to `public.tourist_spots.tourist_id`. |
| `day_of_week` | `smallint` | ISO weekday: `1` Monday through `7` Sunday. |
| `schedule_status` | `text` | Exactly `open`, `closed`, or `unknown`. |
| `opens_at` | `time` nullable | Local Asia/Manila opening time for an `open` non-24-hour day. |
| `closes_at` | `time` nullable | Local Asia/Manila closing time for an `open` non-24-hour day. |
| `is_24_hours` | `boolean` | `true` only for an `open` day whose times are both null. |

The primary key is `(tourist_id, day_of_week)`. A complete structured schedule
has exactly seven rows, one per weekday. `closed` and `unknown` rows have null
times and `is_24_hours = false`. An open non-24-hour row has both times and
`opens_at <> closes_at`; an overnight interval is represented by
`opens_at > closes_at`. A 24-hour row has null times and
`is_24_hours = true`.

The authenticated Supabase policy exposes schedule rows only when the related
tourist spot is active. The legacy `tourist_spots.opening_hours` text remains
the fallback when no complete structured schedule exists.

## Client status semantics

Evaluate all times in `Asia/Manila`, not the device timezone. For an overnight
interval, the interval belongs to its opening weekday. The opening weekday is
open only from `opens_at` inclusively through midnight; its early-morning
portion is evaluated only as carryover from the previous weekday. The following
weekday remains open after midnight until `closes_at` exclusively. A day with
`unknown` status, a missing child row, or an incomplete seven-row schedule
produces `Hours Unknown`; it must not be treated as closed or open 24/7. For a
complete seven-row schedule, a valid previous-day overnight interval takes
precedence during its carryover window even when the current day's row is
`unknown`; after the carryover closes, the current day's `unknown` status
returns `Hours Unknown`. Navigation remains enabled for closed attractions,
but the UI should warn that the attraction is currently closed.

Suggested response model:

```json
{
  "tourist_id": 42,
  "operating_schedule": {
    "timezone": "Asia/Manila",
    "complete": true,
    "days": [
      {"day_of_week": 1, "status": "closed", "opens_at": null, "closes_at": null, "is_24_hours": false},
      {"day_of_week": 2, "status": "open", "opens_at": "09:00:00", "closes_at": "16:00:00", "is_24_hours": false}
    ],
    "display": ["Tue–Sat: 9:00 AM – 4:00 PM", "Sun–Mon: Closed"],
    "status": "open_now"
  }
}
```

`display` is optional presentation data; clients may reproduce grouping from
the seven rows. `status` is one of `open_now`, `closed_now`, or
`hours_unknown`.

## Shared test cases

1. Museo Sugbo: Tue–Sat 09:00–16:00, Sun–Mon closed => two grouped lines.
2. Seven identical open rows => one cyclic group `Mon–Sun`.
3. Tuesday 22:00–02:00 with Wednesday closed: Tuesday 01:00 is closed,
   Tuesday 22:00 is open, Wednesday 01:00 is open, and Wednesday 02:00 is
   closed.
4. Sunday 22:00–02:00 carries into Monday until 02:00, but Monday before
   Sunday opening time is closed unless another previous-day interval supports
   it.
5. `is_24_hours = true` with null times => open all day.
6. Missing row or `unknown` row => `hours_unknown`, never closed by inference.
7. Exactly 16:00 on a 09:00–16:00 interval => closed; 09:00 is open.
8. Evaluate the same boundary instants in Asia/Manila around midnight and
   daylight-saving-free timezone conversion.
