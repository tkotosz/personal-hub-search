Feature: Apply a document deletion
  In order not to find what was deleted
  As the search service
  I want a deleted thing's document taken out of the index

  Rules:
    - A deletion leaves a tombstone, also for a document the index never had.

  Scenario: A deleted document is taken out
    Given activities sent the activity "a1" titled "Morning ride" at 10:00
    When activities deletes the activity "a1" at 10:10
    Then the event was applied
    And the index holds nothing

  Scenario: A deletion older than the last update changes nothing
    Given activities sent the activity "a1" titled "Morning ride" at 10:10
    When activities deletes the activity "a1" at 10:00
    Then the event changed nothing
    And the index holds the activity "a1" of activities
