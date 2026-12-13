Feature: Complete a reindex
  In order not to find things deleted while no event got through
  As the search service
  I want a service's documents it did not send again removed when it answers a reindex

  Scenario: What was not sent again is removed
    Given activities sent the activity "a1" titled "Morning ride" at 10:00
    And activities sent the activity "a2" titled "Evening run" at 10:00
    And the owner asked for a reindex at 11:00
    And activities sent the activity "a2" titled "Evening run" at 11:01
    When activities answers the reindex with 1 document at 11:02
    Then 1 document is removed
    And the index holds the activity "a2" of activities

  Scenario: Another service's documents stay
    Given files sent the file "f1" titled "Lease contract.pdf" at 10:00
    And the owner asked for a reindex at 11:00
    When activities answers the reindex with 0 documents at 11:02
    Then 0 documents are removed
    And the index holds the file "f1" of files

  Scenario: An answer to a reindex never asked for does nothing
    Given activities sent the activity "a1" titled "Morning ride" at 10:00
    When activities answers an unknown reindex
    Then the answer is ignored
    And the index holds the activity "a1" of activities
