# Asset Management

Society administrators and managers can open Asset Management from the sidebar to create, search, filter and edit one record per physical asset. Security and owner workspaces are unchanged. The register has responsive summary cards, a paginated table and a separate add/edit form. Asset numbers are unique within each society.

Record a name, category, location, optional manufacturer/model/serial, purchase date, warranty expiry and notes. Status distinguishes operational, under repair, out of service and retired; retirement preserves the record. The dashboard's attention queue counts under-repair and out-of-service assets. The register highlights warranties expiring within 30 days, including today, in the society timezone; retired assets are excluded from the expiry queue.

Select an existing vendor and/or service contract or AMC. A contract automatically identifies its vendor; mismatched vendors and cross-society references are rejected. Historical contracts remain selectable and labelled by expiry or termination. No new contract is created by the asset register.

This phase records inventory and condition only: it does not create financial transactions, calculate depreciation, upload asset documents, schedule service visits or create asset-linked complaint tickets. Preventive maintenance and issue reporting are subsequent modules. Warranty reminders are in-app indicators, not SMS/email/push notifications.

The schema is additive; the application's existing MySQL initialization creates chs_assets without modifying existing data. Back up the database before upgrading, then pull the merged main branch and reload CHS App. No manual SQL import is required if the database account has schema creation permissions.
