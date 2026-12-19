# Unreleased changes

- Classes implementing both `ArrayAccess` and `Traversable` are mapped as collections, even when they
  declare their own properties. A class that previously mapped as an ordinary object now receives
  collection elements instead of having its fields hydrated. Declare the element type on the mapped
  property or in the collection's generic PHPDoc (`@extends` or `@implements`). Without that
  information, the mapper reports that it cannot resolve the element type. See
  [mapping nested collections](recipes/nested-collections.md).
