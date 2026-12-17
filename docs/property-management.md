# Property management

Each property has a wing/building, an explicit floor number and a flat/unit number. Use 0 for ground floor, negative numbers for basements and positive numbers for upper floors. Wing and floor are required for flats; shops and other units can leave them unset. Existing wing names are offered as suggestions, and new wings may be typed as required.

Property records are ordered by wing, numeric floor and flat number. The directory has wing and floor filters (including Not set) in addition to search and occupancy/status filters. A flat/unit number must remain unique within its wing; different wings may use the same number. Visitor and resident property dropdowns are grouped by wing and show the floor when known.

On first access after deployment CHS automatically adds a nullable floor_no column to chs_units if it does not exist. Existing properties are preserved with floor Not set, and can be edited manually. Back up MySQL before upgrading and ensure the configured database user has ALTER privileges. No floor is inferred from the flat number. Existing property IDs, resident assignments, visitor links and historical check-in destination text are unchanged.
