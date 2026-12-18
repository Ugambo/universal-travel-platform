# Reference data

`airports.csv`: airports with scheduled passenger service and an IATA code (large and medium
airports), derived from [OurAirports](https://ourairports.com/data/) (public domain). Columns:
`iata,name,city,country_code,is_major`. Loaded into the global `airports` table by the migration
`2026_12_19_000100_create_integrations_and_flight_tables`. To refresh, download `airports.csv` from
OurAirports, keep rows with `type` in (`large_airport`, `medium_airport`), `scheduled_service=yes`
and a 3-letter `iata_code`, and write the columns above.
