# CCFMS_Basic
A web-based cooperative customer feedback management system for handling complaints, concerns, requests, and inquiries through centralized ticket submission, department routing, monitoring, and tracking.


# CCFMS_Basic
## Cooperative Customer Feedback and Management System

CCFMS_Basic is a standalone web-based system designed to receive, classify, route, monitor, and manage customer feedback and interactions within a cooperative.

The system centralizes complaints, concerns, requests, and inquiries, allowing authorized personnel to handle submissions, coordinate with the appropriate departments, monitor progress, maintain records, and generate reports.

---

## 1. Project Information

| Item | Description |
|---|---|
| Project Name | CCFMS_Basic |
| Full Name | Cooperative Customer Feedback and Management System |
| Project Type | Web-based application |
| Application Scope | Customer feedback and ticket management |
| Architecture | Standalone system |
| Development Status | Requirements establishment and planning |
| Relationship to VRAMS_Basic | Independent project |

## 2. System Objectives

The system aims to:

- Provide customers with an accessible way to submit feedback.
- Centralize complaints, concerns, requests, and inquiries.
- Ensure submissions are directed to the appropriate departments.
- Allow personnel to review, process, and update tickets.
- Monitor ticket priorities, statuses, and processing progress.
- Maintain a historical record of customer interactions.
- Support coordination between departments.
- Generate reports for monitoring and management purposes.
- Improve accountability through activity and audit logs.

## 3. Submission Categories

The system recognizes four primary submission categories.

| Category | Description |
|---|---|
| Complaint | Reports of dissatisfaction, service problems, or unsatisfactory experiences. |
| Concern | Issues or matters raised by customers that require attention but may not necessarily constitute a complaint. |
| Request | Requests for assistance, cooperative services, or other actions. This includes service requests such as water delivery. |
| Inquiry | Questions regarding cooperative services, policies, procedures, or other information. |

**Important:** Requests and service requests are treated as one category to avoid overlapping classifications.

## 4. Customer Submission

Customers must be able to submit feedback through the customer-facing submission interface.

### 4.1 Required and Optional Information

| Field | Requirement | Description |
|---|---|---|
| Full Name | Required | First name and surname are required. Middle name is optional. |
| Contact Method | Required | Phone, Email, or Facebook. |
| Contact Information | Required | Corresponding contact detail based on the selected contact method. |
| Email Address | Optional | Additional email contact information. |
| Department | Required | Department associated with the submission. |
| Category | Required | Complaint, Concern, Request, or Inquiry. |
| Description | Required | Details of the customer's submission. |
| Previous Ticket | Optional | Reference to a previously submitted ticket. |

### 4.2 Contact Methods

Available contact methods:

- Phone (default selection)
- Email
- Facebook (requires a Facebook profile URL)

The contact information field must correspond to the selected contact method.

### 4.3 Customer Ticket Page

Customers should have access to a ticket page where they can view relevant information about their submission and its progress.

### 4.4 Customer Verification

- Customer submissions have a two-working-day verification period.
- Resubmissions linked to a previous ticket must create a new ticket.
- A linked resubmission must automatically receive Critical priority.
- Previous ticket records and their histories must remain preserved.

## 5. Ticket Management

The system must support the management of customer submissions throughout their processing lifecycle.

### 5.1 Ticket Intake

Tickets may originate from two sources:

1. Customer-submitted tickets through the public submission interface.
2. Staff-submitted tickets entered by authorized personnel.

### 5.2 Department Routing

- Tickets must be associated with the appropriate department and category.
- Department and category selections must undergo validation.
- Tickets must be routed to the responsible department.
- Authorized personnel must be able to transfer tickets when necessary.
- Transferring a ticket must not reset its existing processing timer.

### 5.3 Ticket Priorities

The system uses four priority levels:

| Priority | Description |
|---|---|
| Low | Low-urgency submissions. |
| Normal | Regular submissions requiring standard processing. |
| High | Submissions requiring increased attention. |
| Critical | Urgent submissions requiring immediate attention. |

Critical incidents, such as water leaks, must trigger immediate alerts.

Linked customer resubmissions must also receive Critical priority.

### 5.4 Ticket Statuses

The established workflow includes:

- Submitted
- Assigned
- Processing
- On Hold
- Done
- CR

Status transitions and their associated business rules will be documented further during workflow design.

## 6. Notifications and Alerts

The notification system must support the following behavior:

- Normal submissions generate notifications unless notifications have been muted.
- Critical incidents must generate immediate alerts.
- Mandatory escalation alerts must remain active even when ordinary notifications are muted.
- Priority changes and important ticket developments should be reflected in the appropriate monitoring workflow.

## 7. Ticket History and Audit Logs

The system must maintain historical records to support accountability and traceability.

### Requirements

- Preserve previous ticket records and their histories.
- Record staff modifications to ticket information.
- Maintain before-and-after values for staff changes.
- Record timestamps using server-generated timestamps.
- Maintain records of ticket activities and changes.
- Automatically delete audit logs after one year.

Audit logging must provide a reliable history of staff actions and ticket modifications.

## 8. Responses and Reporting

### 8.1 Customer Responses

The system must support the handling and documentation of customer responses.

The established CR workflow includes:

- Manual response through Gmail.
- Preparation and compilation of the corresponding report.
- Returning the report through the established workflow.

The detailed meaning and operational rules of CR will be specified during workflow documentation.

### 8.2 Reports

The system must support compiling and sending reports related to customer submissions and their handling.

Reporting requirements will be expanded during the system design phase.

## 9. Core System Modules

The planned system modules include:

| Module | Purpose |
|---|---|
| Customer Submission | Accept customer complaints, concerns, requests, and inquiries. |
| Ticket Management | Manage submitted tickets and their processing lifecycle. |
| Department Management | Organize departments responsible for handling submissions. |
| Ticket Routing | Assign and transfer tickets to the appropriate departments. |
| Priority Management | Classify tickets according to urgency. |
| Notification Management | Handle regular notifications and mandatory escalation alerts. |
| Customer Ticket Tracking | Allow customers to view relevant ticket information. |
| Staff Intake | Allow authorized personnel to encode submissions. |
| Response Management | Manage and document customer responses. |
| Reports | Compile and generate operational reports. |
| Audit Logs | Record staff actions and changes for accountability. |

## 10. Development Principles

CCFMS_Basic will follow these development principles:

1. **Requirements First** – Establish business rules and workflows before implementation.
2. **Modular Development** – Develop system features in manageable, independent modules.
3. **Data Integrity** – Preserve ticket records and historical information.
4. **Accountability** – Maintain reliable records of staff actions and modifications.
5. **Practicality** – Prioritize features that address actual cooperative operations.
6. **Maintainability** – Keep the codebase organized and understandable.
7. **Scalability** – Allow future improvements without requiring major architectural changes.

## 11. Development Roadmap

The project will be developed incrementally.

| Phase | Description | Status |
|---|---|---|
| 1 | Establish system requirements | In Progress |
| 2 | Document complete workflows and business rules | Pending |
| 3 | Design database architecture | Pending |
| 4 | Design user interface and experience | Pending |
| 5 | Establish application architecture | Pending |
| 6 | Implement core system modules | Pending |
| 7 | Conduct functional and integration testing | Pending |
| 8 | Deployment and documentation | Pending |

## 12. Future Documentation

The following areas require further specification before implementation:

- Detailed customer submission and verification workflow.
- Complete department structure and responsibilities.
- Staff roles, permissions, and access restrictions.
- Ticket assignment and reassignment rules.
- Complete status transition rules.
- Processing timers and escalation conditions.
- Customer notification and communication procedures.
- Detailed CR workflow.
- Report formats and reporting schedules.
- Database relationships and retention policies.
- Technical architecture and deployment requirements.

These items will be established progressively as the project requirements are finalized.

---

## 13. Project Independence

CCFMS_Basic is a standalone application.

It is developed independently of VRAMS_Basic and other cooperative systems. It will maintain its own codebase, database architecture, and deployment configuration.

Although both projects may share similar development practices and interface design principles, their business logic and data structures will remain separate.

---

**Project:** CCFMS_Basic  
**System:** Cooperative Customer Feedback and Management System  
**Documentation:** Initial Project README  
**Purpose:** Establish the project's identity, scope, objectives, and currently agreed requirements.
