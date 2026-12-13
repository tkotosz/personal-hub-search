Feature: Request a reindex
  In order to fill the index again
  As the owner
  I want to ask every service, or some, to send their documents again

  Rules:
    - A service name is a-z, 0-9 and -, starting with a letter.

  Scenario: Every service is asked
    When the owner asks for a reindex
    Then "search.reindex.requested" is announced for every service

  Scenario: Some services are asked
    When the owner asks activities and files for a reindex
    Then "search.reindex.requested" is announced for activities and files

  Scenario: A name no service can have is refused
    When the owner asks "Activities!" for a reindex
    Then the service name at 0 is refused
    And nothing is announced
