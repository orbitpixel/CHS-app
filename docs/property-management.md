# Property management

Each property has a wing/building and a flat/unit number. Wing is required for flats; shops and other units may leave it unset. Existing wing names are offered as suggestions, and new wings may be typed as required.

The directory is ordered by wing and flat number, with wing, search, occupancy and status filters. A flat/unit number must remain unique within its wing; different wings may use the same number. Owner registration uses the configured wing and flat-number dropdowns. Visitor and resident property dropdowns are grouped by wing.

To add properties in bulk, download the CSV template from Property Management → Import CSV. Required columns: wing, flat_number, unit_type. Optional columns: area_sqft, occupancy_declaration. Validate and preview before confirming. Existing records are never overwritten.

Property IDs, owner links, resident assignments, visitor links and existing historical data are preserved. Older databases may retain the unused nullable floor_no column; the application no longer reads or writes it, and new installs do not create it. No manual database migration is required.
