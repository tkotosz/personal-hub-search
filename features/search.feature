Feature: Search
  In order to find my things across every service
  As the owner
  I want the documents matching my words, with the matching words marked, or what I mean by them

  Rules:
    - Blank words find nothing, not everything.
    - Filters keep only the services or types asked for.
    - A document with every word comes before what only the meaning found; one found by both comes first.
    - A thing called exactly what was asked for comes before every other.
    - One thing is found once: a memory about a found record is that record's memory, no hit of its own.
    - By date, only the words count: a poor match must not come first for being new.
    - When the embedder does not answer, the words are searched for, and the answer says so.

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

  Scenario: What is found by words and meaning comes first
    Given "lamp" and "lámpa" mean the same
    And media sent the movie "m1" titled "A lámpa" at 10:00
    And inventory sent the described item "i1" titled "Lámpa for the desk" at 10:00
    And inventory sent the described item "i2" titled "Floor lamp" at 10:00
    And the worker gave documents their meaning
    When the owner searches for "lámpa"
    Then the hits are "Lámpa for the desk, A lámpa, Floor lamp"
    And "Floor lamp" was found by its meaning only

  Scenario: A thing called exactly what was asked for comes first
    Given "tihany" and "peninsula" mean the same
    And inventory sent the described item "i1" titled "Map of Tihany" at 10:00
    And brain sent the place "p1" titled "Tihany" at 10:00
    And the worker gave documents their meaning
    When the owner searches for "tihany"
    Then the hits are "Tihany, Map of Tihany"

  Scenario: A record and the memory about it are found once
    Given activities sent the activity "a1" titled "Morning ride to Tihany" at 10:00
    And brain sent the memory "n1" titled "Morning ride to Tihany" about "a1" of activities at 10:00
    When the owner searches for "tihany"
    Then the hits are "Morning ride to Tihany"
    And the first hit is of activities, with the memory "/memorys/n1"

  Scenario: A memory whose record is not found is a hit of its own
    Given activities sent the activity "a1" titled "Morning ride" at 10:00
    And brain sent the memory "n1" titled "The day the chain broke" about "a1" of activities at 10:00
    When the owner searches for "chain"
    Then the hits are "The day the chain broke"

  Scenario: By date only the words count
    Given "lamp" and "lámpa" mean the same
    And inventory sent the described item "i1" titled "Floor lamp" at 10:00
    And the worker gave documents their meaning
    When the owner searches for "lámpa" by date
    Then there are no hits

  Scenario: Without the embedder the words are searched for
    Given files sent the file "f1" titled "Tihany map.pdf" at 10:00
    And the embedder does not answer
    When the owner searches for "tihany"
    Then the hits are "Tihany map.pdf"
    And the answer says the meaning was skipped
