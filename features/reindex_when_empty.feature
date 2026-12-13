Feature: Reindex when the index is empty
  In order to have something to find after the index was emptied
  As the search service's worker, starting
  I want every service asked to send its documents when the index is empty

  Rules:
    - Not again within an hour of the last reindex asked for.

  Scenario: An empty index asks every service
    When the worker starts
    Then "search.reindex.requested" is announced for every service

  Scenario: An index with documents asks nothing
    Given activities sent the activity "a1" titled "Morning ride" at 10:00
    When the worker starts
    Then nothing is announced

  Scenario: A reindex asked lately is not asked again
    Given the owner asked for a reindex 30 minutes ago
    When the worker starts
    Then only one reindex was asked for
