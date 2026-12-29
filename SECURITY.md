# Security

Please do not open a public issue for a vulnerability. [Report it privately](https://github.com/pdmfc/filament-ai-filters/security/advisories/new) instead, with the steps to reproduce it.

Only the latest release receives security fixes.

## What counts as a vulnerability here

The answer of the model is treated as untrusted input. If a description, an option label or an answer can make the package do something a person could not do by hand in the filters of the same table, we want to know. Examples are filtering by a field that is not on offer, reaching related records outside the scope of a filter, or running HTML in a notification.

A model that misreads a description is not a vulnerability. Please open an issue for that.
