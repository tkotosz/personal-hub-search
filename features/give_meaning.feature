Feature: Give documents their meaning
  In order to find a thing by asking for it in other words, or in another language
  As the search service's worker
  I want the documents that describe something compared by meaning

  Rules:
    - Only a document its sender calls described is compared by meaning.
    - A document is found by its words at once, and by its meaning once the worker came to it.
    - A text is embedded once: sent again unchanged, it keeps its meaning.
    - Another version of the model makes every meaning anew.

  Background:
    Given "lamp" and "lámpa" mean the same

  Scenario: A described document is found by its meaning
    Given inventory sent the described item "i1" titled "Floor lamp" at 10:00
    When the worker gives documents their meaning
    Then 1 document was given its meaning
    And asking for "lámpa" finds "Floor lamp"

  Scenario: A document that is not described is found by its words only
    Given media sent the movie "m1" titled "The lamp" at 10:00
    When the worker gives documents their meaning
    Then 0 documents were given their meaning
    And nothing is found for "lámpa"
    And asking for "lamp" finds "The lamp"

  Scenario: A document sent again unchanged is not embedded again
    Given inventory sent the described item "i1" titled "Floor lamp" at 10:00
    And the worker gave documents their meaning
    And inventory sent the described item "i1" titled "Floor lamp" at 11:00
    When the worker gives documents their meaning
    Then 0 documents were given their meaning
    And asking for "lámpa" finds "Floor lamp"

  Scenario: A changed document waits for its new meaning
    Given inventory sent the described item "i1" titled "Floor lamp" at 10:00
    And the worker gave documents their meaning
    And inventory sent the described item "i1" titled "Desk lamp" at 11:00
    When the worker gives documents their meaning
    Then 1 document was given its meaning
    And asking for "lámpa" finds "Desk lamp"

  Scenario: A deleted document waits for nothing
    Given inventory sent the described item "i1" titled "Floor lamp" at 10:00
    And inventory deleted the item "i1" at 10:05
    When the worker gives documents their meaning
    Then 0 documents were given their meaning

  Scenario: A new model makes every meaning anew
    Given inventory sent the described item "i1" titled "Floor lamp" at 10:00
    And the worker gave documents their meaning
    And the embedder has a new model
    When the worker gives documents their meaning, checking the model
    Then 1 document was given its meaning
    And asking for "lámpa" finds "Floor lamp"

  Scenario: The embedder does not answer
    Given inventory sent the described item "i1" titled "Floor lamp" at 10:00
    And the embedder does not answer
    When the worker gives documents their meaning
    Then the documents wait
    And asking for "lamp" finds "Floor lamp"
