=== Quiz and Survey Master (QSM) – Quiz Maker & Survey Maker ===
Contributors: quizsurvey,expresstech
Tags: quiz, survey, quiz maker, survey maker, exam
Requires at least: 5.0
Tested up to: 7.1
Requires PHP: 5.4
Stable tag: 11.3.6
License: GPLv2
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Quiz maker & survey maker for WordPress. Build quizzes, surveys, exams & assessments with scoring, results pages & lead capture — free & easy.

== Description ==

**Quiz and Survey Master (QSM) is a free quiz maker and survey maker for WordPress** — trusted by **40,000+ websites** and rated **4.7★ from 1,200+ reviews**. QSM is the all-in-one **WordPress quiz plugin** for building unlimited quizzes, surveys, exams, assessments, and trivia quizzes — with a drag-and-drop builder, score-based results pages, and built-in lead capture. No code required.

Whether you're an educator scoring exams, a marketer running a lead-gen quiz, or a business gathering survey feedback, QSM gives you everything you need to build quizzes and surveys that grow with you.

[Live demo »](https://quizandsurveymaster.com) · [Documentation »](https://quizandsurveymaster.com/docs/)

= Why QSM is the go-to WordPress quiz maker =

* **Unlimited quizzes & questions** — build as many quizzes, surveys, and exams as you need, each with unlimited questions.
* **12+ question types** — multiple choice, true/false, dropdowns, open-ended, fill-in-the-blank, file upload, captcha, and more.
* **Drag-and-drop + Block Editor** — assemble quizzes visually, or drop a quiz straight into any post or page with the QSM block.
* **Score-based results pages** — show different results, messages, or redirects for different score ranges (perfect for graded quizzes and personality tests).
* **Flexible grading** — points, percentages, and custom grading systems for exams and certifications.
* **Fully responsive** — every quiz and survey looks great on mobile, tablet, and desktop.

= Popular ways to use QSM =

* **Graded exams & online assessments** — score answers automatically, set pass marks, and show a tailored results page.
* **Personality & outcome quizzes** — map score ranges to different results ("Which plan is right for you?").
* **Trivia quizzes** — engage visitors and keep them on your site longer.
* **Lead-generation quizzes** — capture an email before or after the quiz and follow up automatically.
* **Surveys, feedback forms & polls** — gather customer feedback, NPS, and market research from the same builder.

= A complete WordPress survey maker =

Turn QSM into a powerful survey tool to gather feedback and market research. Build survey forms, feedback forms, and polls in minutes, share them anywhere, and analyze responses in your dashboard.

* Unlimited surveys and questions
* Custom styling, text blocks, button labels, and template variables
* Export and share findings across platforms

= Capture leads & grow your list =

QSM's **built-in contact form** turns quiz-takers into email subscribers — capture leads before or after a quiz, then follow up automatically with **custom email templates**. Your quiz becomes a lead-generation engine.

= Reporting & analytics =

Track every submission with detailed **quiz reporting and analytics** — scores, response breakdowns, and results — so you can see exactly how people engage with your quizzes, surveys, and polls.

= Built for =

Educators and schools · training and HR teams · agencies · marketers running trivia and lead-gen quizzes · anyone who needs a free WordPress quiz or survey.

= Elevate your quizzes & surveys with QSM Pro =

Go further with **QSM Pro** — premium question types, advanced reporting, integrations (Mailchimp, ActiveCampaign, and more), conditional logic, certificates, and beautiful premium quiz themes. [Explore QSM Pro »](https://quizandsurveymaster.com/pricing/)

== Installation ==

This section describes how to install the plugin and get it working.

* Navigate to Add New Plugin page within your WordPress
* Search for Quiz And Survey Master
* Click Install Now link on the plugin and follow the prompts
* Activate the plugin through the 'Plugins' menu in WordPress

== Frequently Asked Questions ==

= Is Quiz and Survey Master free? =
Yes. The core quiz maker and survey maker is 100% free. Advanced features are available in QSM Pro.

= Can I use QSM as a survey maker, not just a quiz maker? =
Absolutely. QSM builds quizzes, surveys, exams, assessments, polls, and feedback forms from the same interface.

= What question types are supported? =
12+ types, including multiple choice, true/false, dropdown, open-ended, fill-in-the-blank, file upload, and captcha.

= Can I show different results based on the score? =
Yes. Create multiple results pages tied to score ranges — ideal for graded exams, quizzes, and personality tests.

= Can I collect leads and email addresses? =
Yes. The built-in contact form captures leads, and custom email templates let you follow up automatically.

= Does QSM work with the WordPress Block Editor? =
Yes. Add any quiz or survey to a post or page with the QSM block, or use the drag-and-drop builder.

= Where can I get support? =
Free support is on the [WordPress.org support forum](https://wordpress.org/support/plugin/quiz-master-next/); Pro customers get priority support at quizandsurveymaster.com.

= Where do I report security bugs found in this plugin? =

Please report security bugs found in the source code of the Quiz And Survey Master plugin through the [Patchstack Vulnerability Disclosure  Program](https://patchstack.com/database/vdp/9e5fb395-726e-4cf4-86fd-84d1608504e1). The Patchstack team will assist you with verification, CVE assignment, and notify the developers of this plugin.

== Screenshots ==

1. Quiz and survey dashboard — manage every quiz, survey, and exam in one place
2. Create a new quiz or survey with the drag-and-drop builder
3. Add questions and answers — 12+ question types
4. Question bank and per-question settings
5. All your quizzes and surveys at a glance
6. Built-in contact form to capture leads
7. Style tab — customize colors, fonts, and layout
8. Featured images for quizzes and questions
9. Front-end quiz view with answer feedback
10. Score-based answer and results display
11. Quiz stats — track submissions and completion
12. Reporting and analytics — scores and response breakdowns
13. Customize quiz themes to match your brand
14. QSM Breeze premium theme
15. QSM Fragrance premium theme
16. QSM Ivory premium theme
17. QSM Pool premium theme
18. Database and submission records

== Changelog ==

= 11.3.6 (December 30, 2026) =
* Security: Fixed stored XSS in social share links, and quiz entry and try limits of zero or less are now ignored.
* Security: Fixed a denial-of-service issue in template variables triggered by a crafted contact email.
* Security: Encoded square brackets in quiz page URLs to prevent shortcode injection.

= 11.3.5 (December 18, 2026) =
* Feature: Added the qsm_question_wrapper_class and qsm_question_wrapper_content filters to customize the question wrapper in the new rendering system.
* Bug: Fixed missing answer colours in result emails (WordPress 7.2+) and file upload validation in the new rendering system.
* Bug: Fixed the answer review listing questions in the wrong order when a question limit is set.
* Bug: Fixed duplicate unique_id indexes on the results table, and removed existing duplicates on update.
* Enhancement: Removed the QSM Recent Logs section from the About > System Info page.
* Security: Fixed QSM AJAX authorization to prevent Contributors from accessing other authors' quiz questions.
* Security: Escaped quiz names, scheduled timeframe messages, and pagination labels.
* Security: Hardened handling of the payment ID parameter on the quiz page.

= 11.3.4 (December 7, 2026) =
* Feature: Added a new filter to let add-ons access answer data for in-browser answer checks.
* Bug: Fixed answer styling, answer locking, and Excel file upload issues in the new rendering system.
* Bug: Fixed category conditions with special characters and selection persistence on the Emails and Results Pages tabs.
* Bug: Fixed email formatting, square bracket display, and file cleanup when deleting quiz results.
* Enhancement: Deleting quiz results now also deletes their uploaded files.
* Security: Fixed stored XSS, public exposure of quiz answer keys, and unauthorized score manipulation.
* Security: Secured file uploads, escaped user-submitted content, and fixed PHP object injection.

= 11.3.3 (November 27, 2026) =
* Security: Fixed an issue allowing unauthenticated users to manipulate quiz scores via hidden question inputs.

= 11.3.2 (November 17, 2026) =
* Feature: Abilities API create-question and update-question now support an optional description below the question title.
* Bug: Fixed "Limit answers" issues with randomization, grading, and correct answer display.
* Bug: Fixed answer label ordering and WPML translation issues affecting answers and image captions.
* Bug: Fixed reCAPTCHA v3 preventing quiz submission in the new rendering system.
* Bug: Fixed Abilities API issues with programmatic installations, missing Submit buttons, and incorrect question title and description saving.
* Security: Fixed Contributor+ vulnerabilities allowing unauthorized access to other authors' questions, answer keys, posts, and quiz settings.

= 11.3.1 (November 11, 2026) =
* Feature: Abilities API now lets AI agents create quizzes, update quiz settings, edit and delete questions, and read quiz results and summaries.
* Feature: Abilities API list-results can now filter results by score range and by pass/fail status.
* Bug: Fixed an error when a question could not be deleted.
* Bug: Fixed correct answers containing square brackets being graded as incorrect.
* Security: Fixed unauthenticated cross-user result disclosure via shortcode injection in quiz answers, contact fields, comments and Polar answers.
* Security: Fixed result disclosure via logged-in users' profile names in the %FULL_NAME% and %USER_NAME% template variables.
* Security: Fixed unauthenticated score manipulation via submitted hidden-question data and out-of-range Polar slider values.
* Security: Fixed unauthenticated cross-quiz question disclosure in lazy-loaded quiz pages.
* Security: Abilities API now checks quiz ownership, so Contributors can no longer read or change other authors' quizzes.

= 11.3.0 (November 2, 2026) =
* Bug: Fixed the Start button submitting the quiz in the new render.
* Bug: Fixed the answer_array error in quick results in the legacy version.
* Security: Fixed Contributor+ SQL injection via stored quiz page data (qpages).

= 11.2.9 (October 23, 2026) =
* Feature: Added an option to disable correct-answer highlighting for wrong responses.
* Bug: Text/HTML, Opt-in, and Captcha fields no longer affect score totals.
* Bug: Improved score accuracy when Text/HTML sections are hidden by conditional logic, including the admin Results column.
* Security: Fixed stored XSS in the question featured image field.
* Security: Fixed PHP Object Injection in quiz Contact tab settings.

= 11.2.8 (October 5, 2026) =
* Bug: Fixed issue where the QSM block creates blank question copies when a quiz is embedded twice.
* Security: Fixed stored XSS via question length settings and resolved a question-save IDOR vulnerability.
* Security: Blocked PHP Object Injection vulnerabilities via the quiz option element.
* Security: Prevented unauthenticated shortcode injection flaws via the result unique_id.

= 11.2.7 (September 21, 2026) =
* Bug: Respect the Draft/Published status when saving quiz questions.
* Bug: Enforce the question limit when pagination is disabled.
* Bug: Ensure quiz responses are saved correctly when the quiz page is cached.
* Enhancement: Improved icon display consistency when reloading pages.
* Security: Improved input handling in the Audit Trail to prevent potential cross-site scripting issues.

= 11.2.6 (September 04, 2026) =
* Security: Improved validation of user inputs and query parameters to prevent unauthenticated enumeration of quiz results.

= 11.2.5 (August 24, 2026) =
* Bug: Fixed missing page timer settings for pages without a qpages entry.
* Bug: Fixed JavaScript errors when the questions-per-page setting is 0.
* Bug: Fixed PHP warnings that occurred when duplicating or submitting a quiz.
* Enhancement: Prevented automatic scrolling to the quiz section when loading a homepage.
* Security: Improved QSM login security by adding login attempt rate limiting to prevent repeated failed password attempts.
* Enhancement: Set duplicated quizzes to Draft status instead of Published.
* Enhancement: Improved the Default Questions popup UI in the admin panel.

= 11.2.4 (August 10, 2026) =
* Security: Fixed a Contributor+ ownership bypass by validating author records instead of post meta.
* Security: Fixed a Contributor+ information disclosure issue in REST endpoints by enforcing per-quiz ownership checks
* Security: Restricted the Question Bank picker and CSV import to quizzes owned by the current user
* Security: Added direct file access protection and sanitized lazy-loaded answer IDs.
* Bug: Fixed missing translations for question type names during Question Bank import.
* Bug: Fixed quiz navigator jumping to incorrect pages and question numbers in the new renderer.

= 11.2.3 (July 29, 2026) =
* Feature: Added default settings for newly created questions.
* Bug: Resolved the processing message display configuration issue.
* Bug: Fixed a cookie-related issue affecting embedded quizzes with randomized questions.
* Patch: Improved API request validation for JavaScript alerts involving the question_title parameter.
* Enhancement: Added support for loading custom CSS on the results page.
* Enhancement: Improved bulk import functionality with CSV question download handling.

= 11.2.2 (July 18, 2026) =
* Security: Fixed a Contributor+ stored XSS in the Polar question type where the "required" setting was emitted into an unquoted HTML attribute (CVE-2026-14824). Credit: Meher Sudhakar Abbireddi.
* Security: Fixed a Contributor+ cross-quiz IDOR write in the quiz text-message AJAX handler by enforcing a per-quiz ownership check (CVE-2026-14825). Credit: Revanth Hari Narayana Matte.
* Security: Fixed a Contributor+ cross-quiz information disclosure in the email and results REST GET endpoints by enforcing a per-quiz ownership check (CVE-2026-14826). Credit: Revanth Hari Narayana Matte.
* Security: Fixed a Contributor+ SQL injection via the "randon_category" quiz option by sanitizing category IDs before the query (CVE-2026-15963). Credit: PRISM.

= 11.2.1 (July 15, 2026) =
* Feature: Added an option to display the latest result in the Limited Entry Attempts feature.
* Bug: Fixed a JavaScript bug affecting the answer limit for Multiple Choice question types.
* Patch: Improved API request validation for the question_title parameter.  
* Enhancement: Improved Answer Editor filters and Results Answer attributes.

= 11.2.0 (June 29, 2026) =
* Feature: Added the ability to configure page limits for individual pages when using manual pagination
* Bug: Resolved an issue where the progress bar was not displaying correctly for flashcard questions
* Patch: Fixed a stored Cross-Site Scripting (XSS) vulnerability involving the "question_title" and "unique_id" parameters
* Enhancement: Added support for translating quiz links generated with the "quiz_link" shortcode in WPML
* Enhancement: Improved Media page UI compatibility with WordPress 7

= 11.1.5 ( June 12, 2026 ) =
* Feature: Added the %QSM_ADMIN_EMAIL% template variable to include the admin email in email templates
* Feature: Added %QSM_START_QUIZ_DATE% and %QSM_END_QUIZ_DATE% template variables to display the quiz start and end dates
* Enhancement: Improved validation and security measures when saving quiz email templates
* Enhancement: Strengthened security checks for saving email and result templates

= 11.1.4 ( May 29, 2026 ) =
* Bug: Fixed issues with bulk question imports and file reset functionality
* Patch: Resolved an IDOR vulnerability in REST endpoints that could allow unauthorized quiz and question modifications
* Enhancement: Improved QSM Core UI compatibility with WordPress 7.0
* Enhancement: Added category permission validation with enhanced UI error handling

= 11.1.3 ( May 25, 2026 ) =
* Bug: Resolved result display issues with random questions and answers
* Patch: Fixed a Cross-Site Scripting (XSS) vulnerability in rich answer type questions
* Enhancement: Improved the question hints UI in the new quiz renderer
* Enhancement: Strengthened security validation to get all the questions and user login functions

= 11.1.2 ( May 12, 2026 ) =
* Feature: Added option to enable/disable public result sharing links
* Patch: Addressed an SQL injection vulnerability related to the 'order' and 'limit' parameters
* Bug: Fixed multiple quiz display issue on same page
* Bug: Fixed image display issue in result emails
* Enhancement: Improved date question type real time validation
* Enhancement: Added support for correct answer info in bulk question import CSV

= 11.1.1 ( April 14, 2026 ) =
* Bug: Resolved a key navigation issue with new rendering
* Enhancement: Strengthened security checks for contact field values
* Patch: Fixed shortcode injection vulnerability that could allow unauthorized access to quiz results
* Patch: Addressed an SQL injection vulnerability related to the merged_question parameter

= 11.1.0 ( April 06, 2026 ) =
* Feature: Added support for embedded iframe links, enabling quizzes to be used on external websites
* Feature: Introduced QSM APIs to retrieve quiz data and questions, and to create new questions
* Bug: Resolved real time result issue with fill in the blank questions
* Enhancement: Improved query performance for the quiz dashboard widget

= 11.0.0 ( March 19, 2026 ) =
* Feature: Introduced a new quiz rendering system with fully customizable elements
* Feature: Added advanced customization options for quiz templates, including pagination settings
* Feature: Added control over question layout within quiz templates
* Feature: Added customization options for timer behavior and display
* Feature: Added support for progress bar customization
* Feature: Introduced a complete Question Bank management system
* Feature: Added filtering capabilities within the Question Bank
* Feature: Added edit functionality for existing questions
* Feature: Added options to delete and duplicate questions for quick reuse
* Feature: Added ability to create questions directly in the Question Bank without assigning them to a quiz
* Feature: Added bulk import functionality to upload questions via CSV
* Feature: Added a guided tour for creating and managing questions
* Feature: Added option to customize contact form error messages
* Feature: Added option to modify default email templates
* Feature: Added support for customizing result templates
* Enhancement: Improved database structure for quiz results
* Enhancement: Split result data into main result and result meta tables for better organization
* Enhancement: Optimized storage and retrieval of quiz results
* Enhancement: Improved UI for multiple choice and multi-response question types
* Enhancement: Added validation for phone number fields
* Bug: Fixed repeated log insertion issue
* Bug: Fixed incorrect timestamp handling in result submissions
* Patch: Fixed SQL injection vulnerability related to merged_question parameter

= 10.3.5 ( January 28, 2026 ) =
* Patch: Authentication validation issue affecting update results
* Patch: Added authentication checks when enabling multi-category support for questions

= 10.3.4 ( January 06, 2026 ) =
* Patch: Vulnerability where users can modify or delete quizzes/questions beyond their role permissions
* Enhancement: Added support for using variable in quiz redirect URL


= 10.3.3 ( December 19, 2025 ) =
* Patch: Broken Access Control vulnerability

= 10.3.2 ( December 04, 2025 ) =
* Bug: Patch vulnerability with qsm_dashboard_delete_result function
* Bug: Fixed SQL Injection via is_linking parameter
* Enhancement: Strengthened validation and overall security across quiz questions and other admin pages

= 10.3.1 ( November 11, 2025 ) =
* Bug: Resolved issue with the "Next" button when multiple quizzes are present on a single page
* Bug: Fixed inline results display issue occurring when sequential answers are enabled

= 10.3.0 ( November 5, 2025 ) =
* Feature: Added option to randomize questions within each page
* Feature: Added option to randomize the order of pages only
* Bug: Fixed issue with incorrect inline results for multiple fill-in-the-blank questions


= 10.2.8 ( October 3, 2025 ) =
* Feature: Added option to shuffle questions in edit quiz page
* Bug: Resolved conflict between per-user limits and total quiz limits

= 10.2.7 ( September 8, 2025 ) =
* Bug: Fixed an issue where the quiz page displayed blank if the "End Quiz" section was missing
* Enhancement: Improved file upload question handling to block unwanted file upload
* Enhancement: Added support for the %CONTACT_X% variable in to Email input

= 10.2.6 ( August 13, 2025 ) =
* Security: Completed fix for quiz_answer_random_ids vulnerability using secure unserialize() with allowed_classes => false

= 10.2.5 ( August 8, 2025 ) =
* Feature: Added multi-language support for quiz redirect URLs
* Bug: Fixed issue with %CORRECT_ANSWER% variable in user responses
* Bug: Patched vulnerability in the question bank API
* Bug: Patched vulnerability caused by unserialize() when random answers were enabled
* Enhancement: Improved Results List page UI

= 10.2.4 ( July 29, 2025 ) =
* Feature: Added option to limit quiz attempts by user email

= 10.2.3 ( July 15, 2025 ) =
* Bug: Fixed vulnerability with result and email templates
* Bug: Fixed issue with question count in result PDFs

= 10.2.2 ( June 24, 2025 ) =
* Bug: Fixed issue with answer type options
* Enhancement: Improved question bank popup UI

= 10.2.1 ( June 11, 2025 ) =
* Feature: Added option to display a limited number of random answer choices, always including the correct one
* Enhancement: Added setting to toggle quiz reload warning

= 10.2.0 ( May 21, 2025 ) =
* Feature: Added server-side validation for contact form fields
* Feature: Added option to filter questions by type in the question bank
* Enhancement: Added ability to insert answers at any position
* Enhancement: Refined UI and messaging for popups and alerts
* Enhancement: Added alert to prevent accidental reloads

= 10.1.1 ( April 21, 2025 ) =
* Enhancement: Added option to preload quiz and question feature images
* Fix: Improved keyboard navigation for quizzes
* Fix: Compatibility with WordPress 6.8

= 10.1.0 ( April 10, 2025 ) =
* Feature: Implemented server-side validation for contact form fields
* Feature: Added option to use responses in other questions
* Enhancement: Refined the user interface to align with the WordPress 2024 Dark Theme

= 10.0.3 ( March 17, 2025 ) =
* Feature: Added an option to remove orphaned questions and results
* Feature: Added an option to navigate to any result page
* Bug: Resolved an issue with custom CSS
* Enhancement: Updated the display logic for the result page template

= 10.0.2 ( March 02, 2025 ) =
* Hotfix: Fixed issue while creating new post/page
* Enhancement: Improved question saving option in QSM block

= 10.0.1 ( March 01, 2025 ) =
* Hotfix: Resolved JS warning while saving email template

= 10.0.0 ( Fabuary 28, 2025 ) =
* Feature: Added options to import and create email and result templates
* Feature: Enabled saving questions as drafts
* Feature: Added the ability to link a question across multiple quizzes
* Feature: Added an option to share quizzes on LinkedIn
* Feature: Added a setting to prevent duplicate emails when multiple logic conditions are met
* Feature: Added an option to disable scrolling while submitting a quiz
* Bug: Fixed an issue with inline drop-down question types
* Enhancement: Improved question search feature in question bank
* Enhancement: Improved UI across Quiz, Text, Option, and Email, Result pages
* Enhancement: Enhanced the UI for Dashboard and other related pages

= 9.2.4 ( December 30, 2024 ) =
* Bug: Resolved issue with %TOTAL_QUESTIONS% variable
* Bug: Resolved issue with %MAXIMUM_POINTS% variable

= 9.2.3 ( December 13, 2024 ) =
* Bug: Resolved issue where contact form not showing at quiz end
* Bug: Resolved quiz timer issue for single-page quizzes
* Bug: Fixed PHP warning related to the CONTACT_X variable
* Enhancement: Enhanced the Captcha question type canvas for RTL websites
* Enhancement: Refined user role permissions for improved access control

= 9.2.2 ( November 06, 2024 ) =
* Bug: Fixed issue with text displaying before quiz options
* Bug: Resolved issue with left/right arrow keys in the quiz input box
* Enhancement: Updated API to retrieve results by user ID

= 9.2.1 ( October 16, 2024 ) =
* Bug: Resolved vulnerability issue with question settings
* Bug: Fixed issue with fill in the blanks question type while using random answers
* Bug: Fixed php warning with user permission function

= 9.2.0 ( October 07, 2024 ) =
* Bug: Resolved HTML tag issue with the %USER_ANSWER% variable
* Bug: Fixed the issue with contact form position settings
* Bug: Resolved warning issue in the %TIME_FINISHED% variable
* Enhancement: Optimized performance for random question logic
* Enhancement: Improved user permissions and added additional security checks

= 9.1.3 ( September 12, 2024 ) =
* Feature: Added placeholder customization for short answer and paragraph questions
* Bug: Resolved vulnerability issue with question settings
* Bug: Fixed issue with undefined page redirection

= 9.1.2 ( August 22, 2024 ) =
* Bug: Resolved issue preventing global settings from being saved
* Bug: Resolved progress bar issue in quiz popups
* Enhancement: Reordered real-time answer settings
* Enhancement: Added control in video shortcode

= 9.1.1 ( July 26, 2024 ) =
* Feature: Added option to blacklist email domains in contact form
* Bug: Fixed vulnerability with redirect result URL
* Bug: Fixed issue with question sorting
* Enhancement: Improved quiz navigation with keyboard
* Enhancement: Checked compatibility with WordPress 6.6 and PHP 8.3

= 9.1.0 ( July 11, 2024 ) =
* Feature: Added case-sensitive option to paragraph and short answers question types
* Bug: Fixed vulnerability with quiz settings
* Bug: Fixed php error with quiz categories
* Enhancement: Added option to check database structure

= 9.0.5 ( June 19, 2024 ) =
* Bug: Resolved a security vulnerability
* Bug: Fixed the wpApiSettings JavaScript error
* Bug: Fixed an issue with & character in email templates
* Bug: Fixed the date contact field issue
* Enhancement: Improved contact field UI

= 9.0.4 ( June 10, 2024 ) =
* Enhancement: Improved HTML code management on the result page

= 9.0.3 ( June 08, 2024 ) =
* Bug: Fixed issue with QSM block first question title
* Bug: Fixed issue with next button in single question quiz
* Enhancement: Improved notification messages for better clarity and enhanced user experience

= 9.0.2 ( June 05, 2024 ) =
* Bug: Fixed security vulnerability
* Bug: Resolved an issue causing incorrect display of shortcodes due to invalid quiz IDs
* Bug: Improved user permission checks and input validation for question deletion
* Bug: Fixed validation issue with contact fields
* Feature: Users can resubmit or delete failed submissions
* Enhancement: Improved logic for handling migration queries
* Enhancement: Improved functionality for clicking the Enter key
* Enhancement: Added a Failed Submissions list to the QSM menu
* Enhancement: Improved admin notifications

= 9.0.1 (April 25, 2024) =
* Bug: Fixed date format in %ANSWER_X% variable
* Bug: Resolved PHP warning in Quiz Block editor
* Bug: Fixed an issue in showing the correct answers in a quiz while using random answers
* Enhancement: Improved text feature to accept other language characters in quiz page names
* Enhancement: Added support for using emojis in quiz questions, result pages, and email templates

= 9.0.0 (March 27, 2024) =
* Feature: Implemented a minimum length requirement for text-based question types
* Feature: Introduced a placeholder option for contact fields
* Feature: Added option to set default setting to multiple quizzes
* Feature: Added keyboard navigation functionality to quizzes
* Feature: Implemented support for rounding off points-based variables
* Feature: Integrated APIs for submitting and accessing quizzes and results
* Feature: Added option to duplicate result and email templates
* Bug: Fixed multiple option contact fields translation issue
* Bug: Fixed fill in the blanks question type translation issue
* Bug: Fixed an issue related to quiz submission when using the same quiz twice on the same page
* Bug: Fixed issue with limit questions categorized incorrectly
* Enhancement: Enhanced the user interface of option tabs for improved usability
* Enhancement: Improved the user interface of the upload files question type
* Enhancement: Improve result and email page UI

([Read Full Changelog](https://quizandsurveymaster.com/qsm-changelog/))

== Upgrade Notice ==

= 6.2.1 =
Upgrade to fix cut submit button on mobile issue.
