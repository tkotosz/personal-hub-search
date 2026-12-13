Feature: Purge old tombstones
  In order not to keep deleted things' traces for ever
  As the search service's worker, once a day
  I want tombstones older than 30 days forgotten

  Scenario: Only old tombstones are forgotten
    Given activities deleted the activity "a1" 31 days ago
    And activities deleted the activity "a2" 29 days ago
    When the tombstones are purged
    Then 1 tombstone is forgotten
