# PHP Fiscal Datatypes

- **`Nif`** - Portuguese tax number. Removes all whitespace, requires 9 digits, a first digit
  other than `0` (no official text assigns it) and a valid modulo-11 check digit, and casts to its
  9-digit string.
- **`NifType`** - as returned by `Nif::getType()`, from the first digit:
  - `NATURAL_PERSON` - `1` to `4` (DL 14/2013, art. 4.º).
  - `LEGAL_PERSON` - `5` to `9`: NIPC of `5`, `6`, `8`, `9` (DL 129/98, art. 13.º; Portaria 487/80)
    and entities the AT numbers with `7` (DL 14/2013, arts. 11.º and 16.º).

```php
$nif = Nif::create('123 456 789');

echo $nif;            // '123456789'
$nif->getType();      // NifType::NATURAL_PERSON

Nif::create('123456788'); // throws InvalidNifException
```
