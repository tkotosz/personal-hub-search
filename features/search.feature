Feature: Search
  In order to find my things across every service
  As the owner
  I want the documents matching my words, with the matching words marked

  Rules:
    - Blank words find nothing, not everything.
    - Filters keep only the services or types asked for.

  Scenario: Matching words are marked
    Given activities sent the activity "a1" titled "Morning ride to Tihany" at 10:00
    When the owner searches for "tiha"
    Then the hits are "Morning ride to Tihany"
    And the first hit's title marks "Tihany"

  Scenario: Blank words find nothing
    Given activities sent the activity "a1" titled "Morning ride" at 10:00
    When the owner searches for "   "
    Then there are no hits

  Scenario: A filter keeps only the service asked for
    Given activities sent the activity "a1" titled "Tihany ride" at 10:00
    And files sent the file "f1" titled "Tihany map.pdf" at 10:00
    When the owner searches files for "tihany"
    Then the hits are "Tihany map.pdf"
