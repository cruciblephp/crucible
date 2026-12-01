# The scope

A suite scope written in Markdown (D-210): what a `Pest.php` here would say, in a `php` block.
The tests under `Inner` carry the `scoped` group; a test beside this file does not.

```php
pest()->group('scoped')->in('Inner');
```
