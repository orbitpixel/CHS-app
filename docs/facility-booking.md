# Facility Booking

Admin and Manager configure named facilities for their selected society: category, description, capacity, opening and closing times and active status. Approved flat owners can view active facilities, check availability and request a reservation. Security and unapproved owners have no access.

- Daily single-facility reservations in 30-minute increments, up to 90 days ahead in the society's timezone.
- Pending and approved bookings reserve the entire facility for the interval; adjacent bookings are allowed. No overnight reservations. Capacity is the maximum attendees per booking.
- Management approves or rejects upcoming requests; owners may cancel their own upcoming bookings, and management may cancel any upcoming booking in its society. Rejection/cancellation requires a reason. History shows every transition.
- Availability shows only slot states, never other owners' private booking information.
- Past pending requests display as expired; past approved bookings display as completed. The stored statuses remain available for historical review.
- DB transactions lock the facility during reservations, edits and reviews. Existing upcoming reservations must be resolved before changing capacity, hours or deactivating the facility.
- The dashboard counts future pending requests. New tables are created by the existing non-destructive schema bootstrap.

This version does not collect fees, send automatic notifications or support direct management bookings on behalf of owners, recurring reservations, multiple simultaneous groups or per-weekday hours.

After merging, back up your database, pull the main branch in your XAMPP checkout and reload the app. No manual table import is needed if the configured DB account has the usual schema creation privileges.
