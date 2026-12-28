# Support files of the type tests

The type tests are the [psalm/tester suites](../psalm/README.md) in `tests/psalm/`. This directory holds what their
`psalm.xml` files load:

- `macro-fixtures.php` registers the macros and morph map entries of the `default`, `taint` and `isolated`
  suites, together with `macro-fixtures-class.phpstub` and `macro-fixtures-vendor-style.php`.
- `relation-resolver-fixtures.php` registers the relation resolvers of `opt-in`.
- `stubbed-macroable-root.phpstub` gives one service its own `__call()` in Psalm's view only.
