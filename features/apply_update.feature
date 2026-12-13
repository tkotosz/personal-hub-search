Feature: Apply a document update
  In order to find a thing by what it says now
  As the search service
  I want a service's search document put in the index when it is news

  Rules:
    - A document names its type, id, title and an admin link; one that does not is refused.
    - An event older than the last one applied to the same document changes nothing.
    - A deletion keeps an older update out.

  Scenario: A new document is put in the index
    When activities sends the activity "a1" titled "Morning ride to Tihany" at 10:00
    Then the index holds the activity "a1" of activities

  Scenario: A newer version replaces the document
    Given activities sent the activity "a1" titled "Morning ride" at 10:00
    When activities sends the activity "a1" titled "Ride to the lake" at 10:05
    Then the event was applied
    And a search for "lake" finds "Ride to the lake"

  Scenario: An older version arriving late changes nothing
    Given activities sent the activity "a1" titled "Ride to the lake" at 10:05
    When activities sends the activity "a1" titled "Morning ride" at 10:00
    Then the event changed nothing
    And a search for "lake" finds "Ride to the lake"

  Scenario: An update older than the deletion does not bring the thing back
    Given activities sent the activity "a1" titled "Morning ride" at 10:00
    And activities deleted the activity "a1" at 10:10
    When activities sends the activity "a1" titled "Morning ride" at 10:05
    Then the event changed nothing
    And the index holds nothing

  Scenario: A document without a link is refused
    When activities sends a document without a link
    Then the document is refused because "link is not an admin link"
    And the index holds nothing
