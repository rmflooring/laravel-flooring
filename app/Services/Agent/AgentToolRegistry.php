<?php

namespace App\Services\Agent;

/**
 * JSON tool-schema definitions handed to the Claude Messages API. Modules 1-5 wire up
 * attach_images, attach_document, find_opportunity, update_opportunity,
 * create_opportunity, log_communication, check_status, plus the two meta-tools every
 * task needs to be able to terminate sanely (request_clarification, no_actionable_intent).
 * `undo_last_action` is the only v1 tool not yet built.
 */
class AgentToolRegistry
{
    /** Agent page tools the email agent also uses, so both behave the same way. */
    public const EMAIL_SHARED_TOOLS = ['get_opportunity', 'update_opportunity', 'create_rfm', 'update_rfm', 'search_estimate_catalog', 'create_estimate',
        'check_material_coverage', 'allocate_from_inventory', 'list_returnable_material', 'create_rfc', 'receive_rfc'];

    public static function forEmail(): array
    {
        $shared = array_values(array_filter(self::forCommand(), fn ($t) => in_array($t['name'], self::EMAIL_SHARED_TOOLS, true)));

        return [...self::emailOnly(), ...$shared];
    }

    private static function emailOnly(): array
    {
        return [
            [
                'name' => 'attach_images',
                'description' => 'Attach one or more email image attachments to the resolved opportunity\'s photo gallery. '
                    . 'Only call this when the email is about the opportunity already resolved for this task and contains image attachments.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'opportunity_id' => [
                            'type' => 'integer',
                            'description' => 'The opportunity ID already resolved for this task. Must match exactly.',
                        ],
                        'attachment_indices' => [
                            'type' => 'array',
                            'items' => ['type' => 'integer'],
                            'description' => 'Indices (0-based) of the email\'s image attachments to attach. '
                                . 'Omit or pass an empty array to attach every image attachment on the email.',
                        ],
                        'category' => [
                            'type' => 'string',
                            'enum' => AttachImagesService::CATEGORIES,
                            'description' => 'What the photo(s) depict.',
                        ],
                        'label' => [
                            'type' => 'string',
                            'description' => 'Optional short freetext note about the photo(s), e.g. "kitchen subfloor".',
                        ],
                    ],
                    'required' => ['opportunity_id', 'category'],
                ],
            ],
            [
                'name' => 'attach_document',
                'description' => 'Attach a single email document attachment (PDF, Word doc, or scanned image) to the resolved '
                    . 'opportunity\'s documents. Only call this when the email is about the opportunity already resolved for '
                    . 'this task and contains a document attachment such as a scope of work, contract, or insurance certificate.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'opportunity_id' => [
                            'type' => 'integer',
                            'description' => 'The opportunity ID already resolved for this task. Must match exactly.',
                        ],
                        'attachment_index' => [
                            'type' => 'integer',
                            'description' => 'Index (0-based) of the email\'s document attachment to attach.',
                        ],
                        'document_type' => [
                            'type' => 'string',
                            'enum' => AttachDocumentService::DOCUMENT_TYPES,
                            'description' => 'What kind of document this is.',
                        ],
                        'label' => [
                            'type' => 'string',
                            'description' => 'Optional short freetext note about the document, e.g. "signed by homeowner".',
                        ],
                    ],
                    'required' => ['opportunity_id', 'attachment_index', 'document_type'],
                ],
            ],
            [
                'name' => 'find_opportunity',
                'description' => 'Search for the opportunity an email relates to, using whatever identifying details are '
                    . 'mentioned — client name, job site address, insurance claim number, and/or a job/reference number '
                    . '(RM Flooring\'s own, or a referring company\'s — e.g. "job # 00705807" in a subject line or body). '
                    . 'Call this whenever no opportunity is already resolved for this task and the email appears to '
                    . 'reference an existing job. Returns scored candidates; if a single unambiguous high-confidence '
                    . 'match is found it is automatically resolved for the task. If the result is ambiguous or empty, '
                    . 'use request_clarification rather than guessing.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'client_name' => [
                            'type' => 'string',
                            'description' => 'Name or company name of the customer/client mentioned in the email, if any.',
                        ],
                        'address' => [
                            'type' => 'string',
                            'description' => 'Job site address mentioned in the email, if any.',
                        ],
                        'claim_number' => [
                            'type' => 'string',
                            'description' => 'Insurance claim number mentioned in the email, if any.',
                        ],
                        'job_no' => [
                            'type' => 'string',
                            'description' => 'A job/work-order/reference number mentioned in the email, if any — '
                                . 'RM Flooring\'s own or a referring company\'s. Matched exactly against the opportunity\'s '
                                . 'job number, whatever format it\'s in.',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'create_opportunity',
                'description' => 'Create a brand new opportunity for a job that does not exist in Floor Manager yet '
                    . '(e.g. a new insurance referral or a new lead). Only call this after find_opportunity has already '
                    . 'been tried and found nothing (or only low-confidence matches) — never call it when an '
                    . 'opportunity is already resolved for this task. A duplicate check runs automatically; if a '
                    . 'similar recent opportunity is found, this will fail and you should use request_clarification '
                    . 'instead of retrying.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'client_name' => [
                            'type' => 'string',
                            'description' => 'Name of the job-site contact / homeowner / claimant. The only required field.',
                        ],
                        'parent_customer_name' => [
                            'type' => 'string',
                            'description' => 'Name of an existing parent company to link this job under, exactly as it '
                                . 'should match an existing customer record. This is very often the company that sent or '
                                . 'forwarded the referral itself — a restoration company, property manager, or similar '
                                . '(check the sender\'s organization/domain and email signature, not just who the job is '
                                . 'for) — not only a property manager. Omit entirely if client_name is the only party '
                                . 'involved, or if you\'re not confident of an exact match — a new standalone customer '
                                . 'record will be created and used as both parent and job site, and this can be '
                                . 'corrected later. Never guess at a close-but-not-exact name; if unsure, omit it rather '
                                . 'than risk linking to the wrong company.',
                        ],
                        'address' => [
                            'type' => 'string',
                            'description' => 'Job site address mentioned in the email, if any.',
                        ],
                        'claim_number' => [
                            'type' => 'string',
                            'description' => 'Insurance claim number mentioned in the email, if any.',
                        ],
                        'job_no' => [
                            'type' => 'string',
                            'description' => 'A job/work-order/reference number the referring company (restoration '
                                . 'company, insurer, property manager, etc.) uses for this job, if one is mentioned — '
                                . 'e.g. in the subject line ("Job #00705807") or body. Pass it through as-is, whatever '
                                . 'format it\'s in (a numeric reference, a dated code, etc.) — this becomes the '
                                . 'opportunity\'s job number, matching how these are normally recorded. Omit if no '
                                . 'reference number is mentioned anywhere; leaving it blank for staff to assign is fine.',
                        ],
                        'insurance_company' => [
                            'type' => 'string',
                            'description' => 'Insurance company mentioned in the email, if any.',
                        ],
                        'adjuster' => [
                            'type' => 'string',
                            'description' => 'Insurance adjuster\'s name mentioned in the email, if any.',
                        ],
                        'policy_number' => [
                            'type' => 'string',
                            'description' => 'Insurance policy number mentioned in the email, if any.',
                        ],
                        'dol' => [
                            'type' => 'string',
                            'description' => 'Date of loss mentioned in the email, if any (any recognizable date format).',
                        ],
                        'requires_rfm' => [
                            'type' => 'boolean',
                            'description' => 'Whether this opportunity requires an RFM (site measure) visit. Defaults to '
                                . 'true (a new opportunity almost always needs one) if omitted.',
                        ],
                    ],
                    'required' => ['client_name'],
                ],
            ],
            [
                'name' => 'log_communication',
                'description' => 'Record a summary of an email/correspondence thread onto the resolved opportunity\'s '
                    . 'activity log. Use this when the email is clearly about the opportunity already resolved for this '
                    . 'task, contains information worth preserving (a client update, an adjuster call, a vendor note, '
                    . 'etc.), and no other tool (attach_images, attach_document, update_opportunity) already covers it.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'opportunity_id' => [
                            'type' => 'integer',
                            'description' => 'The opportunity ID already resolved for this task. Must match exactly.',
                        ],
                        'summary' => [
                            'type' => 'string',
                            'description' => 'A concise summary of the correspondence to record on the activity log.',
                        ],
                        'from' => [
                            'type' => 'string',
                            'description' => 'Who the correspondence was from, if identifiable (e.g. a client or adjuster '
                                . 'name) — not necessarily the same as the email\'s From header, which is whoever forwarded it.',
                        ],
                        'category' => [
                            'type' => 'string',
                            'enum' => LogCommunicationService::CATEGORIES,
                            'description' => 'What kind of communication this is.',
                        ],
                    ],
                    'required' => ['opportunity_id', 'summary', 'category'],
                ],
            ],
            [
                'name' => 'check_status',
                'description' => 'Read-only lookup of the resolved opportunity\'s current status — job status, RFM '
                    . '(site measure) status/date, latest estimate status, latest sale status, and assigned project '
                    . 'manager. Use this to answer a status-inquiry email; it concludes the task with the summary as the reply.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'opportunity_id' => [
                            'type' => 'integer',
                            'description' => 'The opportunity ID already resolved for this task. Must match exactly.',
                        ],
                    ],
                    'required' => ['opportunity_id'],
                ],
            ],
            [
                'name' => 'request_clarification',
                'description' => 'Use this when you cannot confidently determine which opportunity the email relates to, '
                    . 'or the request is ambiguous in some other way. Writes a question for a staff member to answer in the dashboard.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'question' => [
                            'type' => 'string',
                            'description' => 'The specific question to ask the requester or a staff reviewer.',
                        ],
                    ],
                    'required' => ['question'],
                ],
            ],
            [
                'name' => 'no_actionable_intent',
                'description' => 'Use this when the email is not an actionable request at all (spam, a newsletter, '
                    . 'an unrelated forward, etc.) and no other tool applies.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => (object) [],
                ],
            ],
        ];
    }

    /**
     * Tool schemas for the staff chat knowledge agent. All read-only. Each tool's
     * execution service re-checks the calling user's role server-side — Claude
     * choosing to call a tool here is never itself authorization.
     */
    public static function forChat(): array
    {
        return [
            [
                'name' => 'search_knowledge_base',
                'description' => 'Search the internal knowledge base (pricing, protocols, policies, SOPs, FAQs) '
                    . 'for information relevant to the staff member\'s question. Returns the best-matching '
                    . 'excerpts, each with the knowledge entry it came from, so the answer can cite its source. '
                    . 'Only returns entries the requesting user\'s role is allowed to see.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'The question or topic to search for.',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'search_labour_catalog',
                'description' => 'Search the labour/installation rate catalog — use this for questions about what '
                    . 'we charge to install or service something (e.g. "what do we charge to install laminate", '
                    . '"hardwood install rate"). Distinct from search_knowledge_base: this is the live labour item '
                    . 'catalog (per labour type, e.g. Laminate, Hardwood, Carpet, LVP/LVT), not written policy docs. '
                    . 'Always includes the sell rate; for users whose role is granted cost visibility, results also '
                    . 'include cost_price and margin_pct — only mention cost/margin if those fields are present in '
                    . 'the result, never infer or estimate them.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'A short keyword or two — a labour type or install method (e.g. "laminate", '
                                . '"hardwood glue down"), not a full sentence. Matching is per-word, so extra words '
                                . 'like "flooring" or "install" don\'t hurt, but keep it concise.',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'search_material_catalog',
                'description' => 'Search the material/product catalog for sell prices — use this for questions about '
                    . 'what a specific product or product line costs the customer (e.g. "price on the Oak Ridge '
                    . 'laminate", "how much is LVP X"). Distinct from search_knowledge_base: this is the live '
                    . 'product catalog, not written policy docs. Always includes the sell price; for users whose '
                    . 'role is granted cost visibility, results also include cost_price and margin_pct — only '
                    . 'mention cost/margin if those fields are present in the result, never infer or estimate them.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'A short keyword or two — a product name, SKU, manufacturer, or product '
                                . 'type/line, not a full sentence. Matching is per-word, so extra words don\'t hurt, '
                                . 'but keep it concise.',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'get_work_order_status',
                'description' => 'Look up a work order\'s current status, schedule, and assigned installer by '
                    . 'its WO number or ID.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'order_id' => [
                            'type' => 'string',
                            'description' => 'The work order number (e.g. "412-26-0001") or numeric ID.',
                        ],
                    ],
                    'required' => ['order_id'],
                ],
            ],
            [
                'name' => 'check_inventory',
                'description' => 'Look up how much of a product is currently available in inventory by its SKU.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'sku' => [
                            'type' => 'string',
                            'description' => 'The product SKU to look up.',
                        ],
                    ],
                    'required' => ['sku'],
                ],
            ],
            [
                'name' => 'get_customer_estimate',
                'description' => 'Look up a customer estimate\'s status, job info, and total by its estimate '
                    . 'number or ID. No line-item pricing breakdown — summary only.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'estimate_id' => [
                            'type' => 'string',
                            'description' => 'The estimate number or numeric ID.',
                        ],
                    ],
                    'required' => ['estimate_id'],
                ],
            ],
            [
                'name' => 'get_schedule_for_crew',
                'description' => 'Look up what an install crew is scheduled to work on for a given date. '
                    . '"Crew" refers to an installer company/person in Floor Manager.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'crew_id' => [
                            'type' => 'string',
                            'description' => 'The installer\'s name or numeric ID.',
                        ],
                        'date' => [
                            'type' => 'string',
                            'description' => 'The date to check, in any recognizable format.',
                        ],
                    ],
                    'required' => ['crew_id', 'date'],
                ],
            ],
        ];
    }

    /**
     * Tools for the Agent page: lookups plus creating/updating customers and
     * opportunities. The executing services re-check the user's own permissions on
     * every call.
     */
    public static function forCommand(): array
    {
        return [
            [
                'name' => 'find_customer',
                'description' => 'Search customers by name, company, phone number, email, address or claim number. '
                    . 'Returns up to 8 matches, each with its id, whether it is a parent customer or a job site '
                    . '(job sites sit under a parent customer), contact details, address, how many opportunities '
                    . 'it has and the 3 most recent. Use this when the user names a person or company, or gives a '
                    . 'phone/email. To list a customer\'s jobs, follow up with list_customer_opportunities.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Name, company, phone number, email, street address or claim number.',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'find_opportunity',
                'description' => 'Find jobs (opportunities) by client name, job site address, insurance claim number '
                    . 'or job number. Returns up to 15 matches ranked by match_score (0-1), each with its id, job '
                    . 'number, status, job site, parent customer, address and project manager. Give whatever the '
                    . 'user mentioned; at least one field is required.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'client_name' => ['type' => 'string', 'description' => 'Customer, homeowner or company name.'],
                        'address' => ['type' => 'string', 'description' => 'Job site street address and/or city.'],
                        'claim_number' => ['type' => 'string', 'description' => 'Insurance claim number.'],
                        'job_no' => ['type' => 'string', 'description' => 'Job number as written on the opportunity.'],
                    ],
                ],
            ],
            [
                'name' => 'list_customer_opportunities',
                'description' => 'List one customer\'s jobs (opportunities), newest first, where the customer is '
                    . 'either the parent customer or the job site. Optionally only one status. Returns the total, '
                    . 'a count per status, and the jobs themselves. The jobs are shown to the user as cards in the '
                    . 'same order, so list them in that order when you mention them.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'customer_id' => ['type' => 'integer', 'description' => 'The customer id (from find_customer).'],
                        'status' => [
                            'type' => 'string',
                            'description' => 'Only jobs with this exact status, e.g. New, Approved, Estimate Sent, '
                                . 'Awaiting Site Measure, In Progress, Lost, Closed.',
                        ],
                        'limit' => ['type' => 'integer', 'description' => 'How many to return, newest first (default 10, max 25).'],
                    ],
                    'required' => ['customer_id'],
                ],
            ],
            [
                'name' => 'create_customer',
                'description' => 'Create a customer. Needs a name or company name AND at least one phone, mobile or '
                    . 'email; ask the user for whatever is missing rather than inventing it. To create a job site '
                    . '(the place the work is done, e.g. a homeowner on an insurance job), pass the parent '
                    . 'customer\'s id as parent_customer_id. The tool first checks for existing customers with the '
                    . 'same phone, email or a very similar name; if it finds any it creates nothing and returns them '
                    . '(shown to the user as cards). Then ask the user whether to use one of those or create a new '
                    . 'one, and only call again with confirmed_new=true if they say create new. Takes effect '
                    . 'immediately; the user gets an Undo link.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Person\'s full name.'],
                        'company_name' => ['type' => 'string', 'description' => 'Company name, if a business.'],
                        'phone' => ['type' => 'string'],
                        'mobile' => ['type' => 'string'],
                        'email' => ['type' => 'string'],
                        'address' => ['type' => 'string', 'description' => 'Street address only (no city).'],
                        'city' => ['type' => 'string'],
                        'province' => ['type' => 'string', 'description' => 'Defaults to BC when an address is given.'],
                        'postal_code' => ['type' => 'string'],
                        'customer_type' => [
                            'type' => 'string',
                            'enum' => ['individual', 'company', 'restoration', 'builder', 'property_manager'],
                            'description' => 'For parent customers only. Default individual.',
                        ],
                        'parent_customer_id' => ['type' => 'integer', 'description' => 'Makes this a job site under that parent customer.'],
                        'claim_number' => ['type' => 'string', 'description' => 'Insurance claim number (job sites).'],
                        'insurance_company' => ['type' => 'string'],
                        'adjuster' => ['type' => 'string'],
                        'policy_number' => ['type' => 'string'],
                        'dol' => ['type' => 'string', 'description' => 'Date of loss, for insurance jobs.'],
                        'confirmed_new' => ['type' => 'boolean', 'description' => 'Only true after the user chose to create a new customer over the possible matches.'],
                    ],
                ],
            ],
            [
                'name' => 'create_opportunity',
                'description' => 'Create a job (opportunity) for an existing parent customer, optionally with a job '
                    . 'site customer under it. Find or create the customers first. Status defaults to New, '
                    . 'requires_measure to true, and the salesperson to Marco Bruni unless the user names someone. '
                    . 'If the customer already has an open opportunity from the last 60 days (or the job number is '
                    . 'already used), it creates nothing and returns those; ask the user and only call again with '
                    . 'confirmed_new=true if they want a new one. Takes effect immediately; the user gets an Undo link.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'parent_customer_id' => ['type' => 'integer', 'description' => 'Who we bill (a parent customer, not a job site).'],
                        'job_site_customer_id' => ['type' => 'integer', 'description' => 'Where the work is: a job site under the parent, or the parent itself for a homeowner job.'],
                        'job_no' => ['type' => 'string', 'description' => 'The job number, if the user gave one (often the insurer\'s file number).'],
                        'status' => ['type' => 'string', 'enum' => \App\Services\Agent\Command\WriteTools::STATUSES],
                        'requires_measure' => ['type' => 'boolean', 'description' => 'Whether a site measure (RFM) is needed. Default true.'],
                        'project_manager_name' => ['type' => 'string', 'description' => 'The parent customer\'s project manager, e.g. a restoration company PM.'],
                        'sales_person_name' => ['type' => 'string', 'description' => 'Only if the user names a salesperson. Default Marco Bruni.'],
                        'confirmed_new' => ['type' => 'boolean', 'description' => 'Only true after the user chose to create a new one over the existing matches.'],
                    ],
                    'required' => ['parent_customer_id'],
                ],
            ],
            [
                'name' => 'update_opportunity',
                'description' => 'Change an existing opportunity: status (with a reason for Lost or Closed), job '
                    . 'number, whether it needs a measure, project manager, or salesperson. Only pass the fields '
                    . 'to change. A job with active sales can\'t be marked Lost. Takes effect immediately; the user '
                    . 'gets an Undo link.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'opportunity_id' => ['type' => 'integer'],
                        'status' => ['type' => 'string', 'enum' => \App\Services\Agent\Command\WriteTools::STATUSES],
                        'status_reason' => ['type' => 'string', 'description' => 'Why it was lost or closed.'],
                        'job_no' => ['type' => 'string'],
                        'requires_measure' => ['type' => 'boolean'],
                        'project_manager_name' => ['type' => 'string'],
                        'sales_person_name' => ['type' => 'string'],
                    ],
                    'required' => ['opportunity_id'],
                ],
            ],
            [
                'name' => 'create_rfm',
                'description' => 'Book a site measure (RFM, request for measure) on a job. Needs the opportunity, '
                    . 'the day and time, and what is being measured. Estimator defaults to Marco Bruni; the site '
                    . 'address defaults to the job site customer\'s address. It goes into the RFM calendar, moves '
                    . 'a New job to Awaiting Site Measure, and emails/texts the estimator (and installer, if any). '
                    . 'The project manager and the customer are only notified if notify_pm / notify_customer is '
                    . 'true, which only happens when the user asks. If the job already has an open measure it books '
                    . 'nothing and returns it; ask whether to change that one or book another (confirmed_new=true). '
                    . 'Takes effect immediately; the user gets an Undo link.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'opportunity_id' => ['type' => 'integer'],
                        'scheduled_at' => ['type' => 'string', 'description' => 'Local (Pacific) date and time, YYYY-MM-DD HH:MM, 24-hour.'],
                        'flooring_types' => [
                            'type' => 'array',
                            'items' => ['type' => 'string', 'enum' => \App\Models\Rfm::FLOORING_TYPES],
                            'description' => 'What is being measured.',
                        ],
                        'estimator_name' => ['type' => 'string', 'description' => 'Only if the user names someone other than Marco.'],
                        'installer_name' => ['type' => 'string', 'description' => 'Only if the user wants an installer to attend.'],
                        'site_address' => ['type' => 'string', 'description' => 'Only if different from the job site\'s address (street only).'],
                        'site_city' => ['type' => 'string'],
                        'site_province' => ['type' => 'string'],
                        'site_postal_code' => ['type' => 'string'],
                        'special_instructions' => ['type' => 'string', 'description' => 'Access notes, lockbox code, who to meet, etc.'],
                        'notify_pm' => ['type' => 'boolean', 'description' => 'Email/text the project manager. Only if asked.'],
                        'notify_customer' => ['type' => 'boolean', 'description' => 'Text the customer. Only if asked.'],
                        'notify_staff' => ['type' => 'boolean', 'description' => 'False only if the user says not to tell the estimator.'],
                        'confirmed_new' => ['type' => 'boolean', 'description' => 'Only true after the user chose to book another measure over the open one.'],
                    ],
                    'required' => ['opportunity_id', 'scheduled_at', 'flooring_types'],
                ],
            ],
            [
                'name' => 'update_rfm',
                'description' => 'Change an existing measure (RFM) by its rfm_id (get_opportunity lists them): reschedule, '
                    . 'change estimator or installer (installer_name "none" removes it), what is measured, address, '
                    . 'instructions, or status (pending, confirmed, completed, cancelled). Only pass what changes. '
                    . 'When the time, address, estimator or installer change, the estimator (and installer) are '
                    . 'notified like the edit form does; PM/customer only if asked. Updates the calendar. Takes '
                    . 'effect immediately; the user gets an Undo link.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'rfm_id' => ['type' => 'integer'],
                        'scheduled_at' => ['type' => 'string', 'description' => 'New local date and time, YYYY-MM-DD HH:MM.'],
                        'flooring_types' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => \App\Models\Rfm::FLOORING_TYPES], 'description' => 'The full new list.'],
                        'estimator_name' => ['type' => 'string'],
                        'installer_name' => ['type' => 'string'],
                        'site_address' => ['type' => 'string'],
                        'site_city' => ['type' => 'string'],
                        'site_province' => ['type' => 'string'],
                        'site_postal_code' => ['type' => 'string'],
                        'special_instructions' => ['type' => 'string'],
                        'status' => ['type' => 'string', 'enum' => \App\Models\Rfm::STATUSES],
                        'notify_pm' => ['type' => 'boolean'],
                        'notify_customer' => ['type' => 'boolean'],
                        'notify_staff' => ['type' => 'boolean', 'description' => 'False only if the user says not to tell the estimator.'],
                    ],
                    'required' => ['rfm_id'],
                ],
            ],
            [
                'name' => 'attach_files',
                'description' => 'Attach files the user sent in this chat to a job (opportunity). They are copied into the '
                    . 'job\'s files the same as uploading them there: photos and videos under Media, everything else '
                    . 'under Documents. File ids are in your instructions under "Files sent in this chat" and in the '
                    . 'message they came with.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'opportunity_id' => ['type' => 'integer'],
                        'file_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Which files to attach.'],
                        'label' => [
                            'type' => 'string',
                            'description' => 'Optional document label, only if it clearly fits: '
                                . \App\Models\OpportunityDocumentLabel::where('is_active', true)->orderBy('id')->pluck('name')->implode(', ')
                                . '. Photos get "Photos" automatically.',
                        ],
                        'description' => ['type' => 'string', 'description' => 'Optional short description, e.g. "Kitchen water damage, before".'],
                    ],
                    'required' => ['opportunity_id', 'file_ids'],
                ],
            ],
            [
                'name' => 'add_note',
                'description' => 'Add a note to a job\'s Notes, as the user (the same as typing it on the job page). Use it for '
                    . 'updates and to log a call, email or visit, e.g. "Called Jane, she wants the measure moved to the afternoon."',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'opportunity_id' => ['type' => 'integer'],
                        'body' => ['type' => 'string', 'description' => 'The note text, in the user\'s words. Max 5000 characters.'],
                    ],
                    'required' => ['opportunity_id', 'body'],
                ],
            ],
            [
                'name' => 'search_estimate_catalog',
                'description' => 'Search the price catalog for estimate lines. kind "material": flooring by manufacturer, '
                    . 'product line, colour, SKU or type (returns product_style_id, unit, sell price, box size). kind '
                    . '"labour": install/prep labour by description or type (returns labour_item_id). kind "freight": '
                    . 'delivery/freight items (returns freight_item_id). Search with a few distinctive words.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => ['material', 'labour', 'freight']],
                        'query' => ['type' => 'string', 'description' => 'e.g. "Torlys Everwood oak", "LVP install", "delivery". Can be empty for freight.'],
                    ],
                    'required' => ['kind', 'query'],
                ],
            ],
            [
                'name' => 'create_estimate',
                'description' => 'Start a Draft estimate on a job with the rooms and lines the user asked for. The job\'s '
                    . 'customer, address, PM, salespeople, default tax and conditions are filled in automatically; prices '
                    . 'come from the catalog unless the user gave one; totals and tax are calculated. Only add lines the '
                    . 'user asked for or that are on a document they sent. Held if the job already has a draft estimate.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'opportunity_id' => ['type' => 'integer'],
                        'rooms' => [
                            'type' => 'array',
                            'description' => 'In order. One room with an empty name if the user named none.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'name' => ['type' => 'string', 'description' => 'Room name, e.g. "Kitchen". Empty if not given.'],
                                    'items' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'kind' => ['type' => 'string', 'enum' => ['material', 'labour', 'freight']],
                                                'product_style_id' => ['type' => 'integer', 'description' => 'For material.'],
                                                'labour_item_id' => ['type' => 'integer', 'description' => 'For labour from the catalog.'],
                                                'freight_item_id' => ['type' => 'integer', 'description' => 'For freight from the catalog.'],
                                                'quantity' => ['type' => 'number', 'description' => 'Exactly as the user gave it, in the line\'s unit. No waste added.'],
                                                'sell_price' => ['type' => 'number', 'description' => 'Only if the user stated a price; otherwise the catalog price is used.'],
                                                'description' => ['type' => 'string', 'description' => 'Labour/freight not in the catalog: what it is (needs sell_price).'],
                                                'labour_type' => ['type' => 'string'],
                                                'unit' => ['type' => 'string', 'description' => 'For a labour/freight line not in the catalog, e.g. SF, LF, EA.'],
                                                'notes' => ['type' => 'string', 'description' => 'Customer-facing note on the line, only if asked.'],
                                            ],
                                            'required' => ['kind', 'quantity'],
                                        ],
                                    ],
                                ],
                                'required' => ['items'],
                            ],
                        ],
                        'notes' => ['type' => 'string', 'description' => 'Estimate notes, only if the user gave some.'],
                        'confirmed_new' => ['type' => 'boolean', 'description' => 'True only after the user said to start another even though a draft exists.'],
                    ],
                    'required' => ['opportunity_id', 'rooms'],
                ],
            ],
            [
                'name' => 'list_materials_to_order',
                'description' => 'List the material lines still to be ordered on a sale (or on every sale of a job): '
                    . 'sale_item_id, room, material, quantity still to order, and the vendor it is usually ordered from. '
                    . 'Also says whether the sale is approved so material can be ordered. Use before create_purchase_order.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'sale_id' => ['type' => 'integer'],
                        'opportunity_id' => ['type' => 'integer', 'description' => 'Instead of sale_id: all of the job\'s sales.'],
                    ],
                ],
            ],
            [
                'name' => 'create_purchase_order',
                'description' => 'Create a purchase order on an approved sale for ONE vendor, with the lines the user asked to '
                    . 'order. Item names, costs and the delivery address are filled in from the sale. The PO is saved '
                    . 'as Pending and is NOT sent to the vendor; someone reviews and sends it in Floor Manager. For a '
                    . 'pickup with a day and time, it goes on the warehouse calendar.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'sale_id' => ['type' => 'integer'],
                        'vendor' => ['type' => 'string', 'description' => 'Vendor name or id, e.g. the usual_vendor from list_materials_to_order.'],
                        'items' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'sale_item_id' => ['type' => 'integer'],
                                    'quantity' => ['type' => 'number', 'description' => 'Only if the user gave a quantity; otherwise all that is still to order.'],
                                ],
                                'required' => ['sale_item_id'],
                            ],
                        ],
                        'fulfillment_method' => ['type' => 'string', 'enum' => ['delivery_site', 'delivery_warehouse', 'delivery_custom', 'pickup'],
                            'description' => 'Delivered to the job site, to our warehouse, to another address, or picked up.'],
                        'delivery_address' => ['type' => 'string', 'description' => 'Only for delivery_custom.'],
                        'expected_delivery_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD, only if the user gave one.'],
                        'pickup_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD, for pickup if given.'],
                        'pickup_time' => ['type' => 'string', 'description' => 'HH:MM 24h, for pickup if given.'],
                        'special_instructions' => ['type' => 'string', 'description' => 'Notes for the vendor, only if the user gave some.'],
                    ],
                    'required' => ['sale_id', 'vendor', 'items', 'fulfillment_method'],
                ],
            ],
            [
                'name' => 'search_stock_catalog',
                'description' => 'Search the product catalog for a stock purchase order (not tied to a sale): product_style_id, '
                    . 'full name, unit, cost, box size when sold by the box, and the usual vendor. Use before create_stock_purchase_order.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Words from the product: type, manufacturer, line, style, colour or SKU.'],
                        'vendor' => ['type' => 'string', 'description' => 'Only that vendor\'s products, if the user named one.'],
                    ],
                    'required' => ['query'],
                ],
            ],
            [
                'name' => 'create_stock_purchase_order',
                'description' => 'Create a purchase order for stock that is NOT tied to a sale (for inventory), for ONE vendor. '
                    . 'Delivered to the warehouse, another address, or picked up. Saved as Pending and NOT sent to the vendor. '
                    . 'For material for a sale, use create_purchase_order instead.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'vendor' => ['type' => 'string', 'description' => 'Vendor name or id.'],
                        'items' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'product_style_id' => ['type' => 'integer', 'description' => 'From search_stock_catalog.'],
                                    'item_name' => ['type' => 'string', 'description' => 'Only for something not in the catalog.'],
                                    'unit' => ['type' => 'string', 'description' => 'Only for something not in the catalog, e.g. EA, BX, SF.'],
                                    'quantity' => ['type' => 'number'],
                                    'cost_price' => ['type' => 'number', 'description' => 'Only if the user gave a cost; required for something not in the catalog.'],
                                    'round_to_boxes' => ['type' => 'boolean', 'description' => 'Only after the tool asked: true rounds up to full boxes, false orders the exact quantity.'],
                                    'notes' => ['type' => 'string', 'description' => 'Note for the vendor on this line, only if given.'],
                                ],
                                'required' => ['quantity'],
                            ],
                        ],
                        'fulfillment_method' => ['type' => 'string', 'enum' => ['delivery_warehouse', 'delivery_custom', 'pickup'],
                            'description' => 'Delivered to our warehouse, to another address, or picked up.'],
                        'delivery_address' => ['type' => 'string', 'description' => 'Only for delivery_custom.'],
                        'expected_delivery_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD, only if the user gave one.'],
                        'pickup_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD, for pickup if given.'],
                        'pickup_time' => ['type' => 'string', 'description' => 'HH:MM 24h, for pickup if given.'],
                        'special_instructions' => ['type' => 'string', 'description' => 'Notes for the vendor, only if the user gave some.'],
                    ],
                    'required' => ['vendor', 'items', 'fulfillment_method'],
                ],
            ],
            [
                'name' => 'check_material_coverage',
                'description' => 'Material coverage for a sale (or every sale of a job): for each material line, how much is '
                    . 'needed, already allocated from inventory, still owed on open purchase orders, still needed, and how '
                    . 'much of that matching stock in inventory could cover. Changes nothing.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'sale_number' => ['type' => 'string', 'description' => 'The sale number people use: "sale #245" is 245. Not the same as sale_id.'],
                        'sale_id' => ['type' => 'integer', 'description' => 'Only if you have the id from a tool result.'],
                        'opportunity_id' => ['type' => 'integer', 'description' => 'Instead of sale_id: all of the job\'s sales.'],
                    ],
                ],
            ],
            [
                'name' => 'allocate_from_inventory',
                'description' => 'Allocate matching stock from inventory to the material lines of an approved sale that still '
                    . 'need material (not counting what is already on a purchase order), oldest stock first, and add it to '
                    . 'the sale\'s pick ticket. Without confirmed=true it only returns the plan and changes nothing: show the '
                    . 'plan, ask the user to confirm, then call again with confirmed=true.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'sale_number' => ['type' => 'string', 'description' => 'The sale number people use: "sale #245" is 245. Not the same as sale_id.'],
                        'sale_id' => ['type' => 'integer', 'description' => 'Only if you have the id from a tool result.'],
                        'sale_item_ids' => ['type' => 'array', 'items' => ['type' => 'integer'],
                            'description' => 'Only these material lines, if the user named some. Omit for every line.'],
                        'confirmed' => ['type' => 'boolean', 'description' => 'True only after the user said yes to the plan.'],
                    ],
                ],
            ],
            [
                'name' => 'list_returnable_material',
                'description' => 'Material that went out to a job on pick tickets and can come back on an RFC (return from '
                    . 'customer): per pick ticket line, delivered, already returned, already on a draft RFC, and how much can '
                    . 'still be returned. Use before create_rfc. Changes nothing.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'sale_number' => ['type' => 'string', 'description' => 'The sale number people use: "sale #245" is 245. Not the same as sale_id.'],
                        'sale_id' => ['type' => 'integer', 'description' => 'Only if you have the id from a tool result.'],
                        'opportunity_id' => ['type' => 'integer', 'description' => 'Instead of a sale: all of the job\'s sales.'],
                    ],
                ],
            ],
            [
                'name' => 'create_rfc',
                'description' => 'Create an RFC (return from customer) as a Draft for material coming back from a job, one RFC per '
                    . 'pick ticket. Nothing goes back into inventory until receive_rfc.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'sale_number' => ['type' => 'string', 'description' => 'The sale number people use: "sale #245" is 245.'],
                        'sale_id' => ['type' => 'integer', 'description' => 'Only if you have the id from a tool result.'],
                        'items' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'pick_ticket_item_id' => ['type' => 'integer', 'description' => 'From list_returnable_material.'],
                                    'quantity' => ['type' => 'number'],
                                    'condition' => ['type' => 'string', 'enum' => ['good', 'damaged', 'partial'], 'description' => 'good unless the user said otherwise.'],
                                    'notes' => ['type' => 'string', 'description' => 'Only if the user gave a note for this line.'],
                                ],
                                'required' => ['pick_ticket_item_id', 'quantity'],
                            ],
                        ],
                        'reason' => ['type' => 'string', 'description' => 'Why it is coming back, if the user said (e.g. leftover, wrong colour).'],
                        'notes' => ['type' => 'string', 'description' => 'Only if the user gave notes.'],
                    ],
                    'required' => ['items'],
                ],
            ],
            [
                'name' => 'receive_rfc',
                'description' => 'Receive a draft RFC: puts its material back into inventory and marks it returned on the pick '
                    . 'ticket. Only after the user said yes to putting it back into inventory. Can\'t be undone by the agent.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'rfc_number' => ['type' => 'string', 'description' => 'e.g. RFC-21-72, from create_rfc.'],
                        'received_by' => ['type' => 'string', 'description' => 'Only if the user said who received it; otherwise the user.'],
                    ],
                    'required' => ['rfc_number'],
                ],
            ],
            [
                'name' => 'describe_data',
                'description' => 'See what business data you can query with run_query. With no tables: the list of tables '
                    . 'and what each holds. With tables: their columns, types, what each id column links to, and the '
                    . 'values short code columns take (status, item_type, unit...). Call this before writing a query '
                    . 'on tables you haven\'t looked at in this chat.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'tables' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Up to 8 table names. Omit for the list.'],
                    ],
                ],
            ],
            [
                'name' => 'run_query',
                'description' => 'Run one read-only SQL SELECT (MariaDB) against the Floor Manager database to answer a '
                    . 'question the other tools can\'t: which jobs used a product, how much of something we sold, totals '
                    . 'by month or salesperson, counts, comparisons. Only the tables describe_data lists. No comments, '
                    . 'variables or semicolons. Returns up to 200 rows; aggregate in SQL (COUNT, SUM, GROUP BY) rather '
                    . 'than pulling raw rows.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'sql' => ['type' => 'string', 'description' => 'One SELECT or WITH ... SELECT statement.'],
                        'purpose' => ['type' => 'string', 'description' => 'A few words on what this query answers, for the log.'],
                    ],
                    'required' => ['sql', 'purpose'],
                ],
            ],
            [
                'name' => 'undo_action',
                'description' => 'Undo something you created, booked or changed earlier in this chat, by its action id (listed '
                    . 'in your instructions under "Changes made in this chat"). Refused once something else depends '
                    . 'on the record, e.g. an estimate on a new opportunity, or if someone has edited it since.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => ['action_id' => ['type' => 'integer']],
                    'required' => ['action_id'],
                ],
            ],
            [
                'name' => 'get_opportunity',
                'description' => 'Get the full current status of one job (opportunity) by its id: status, people, '
                    . 'customers, latest measure, estimates, sales, purchase orders (whether material was ordered, vendor, '
                    . 'expected delivery, what has been received), work orders (installer and schedule) and pick '
                    . 'tickets (warehouse status, pickup or delivery date, where it is staged), the latest notes and '
                    . 'how many photos and documents it has. Use this for any '
                    . 'question about where a job is at, once you know which opportunity it is.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'opportunity_id' => ['type' => 'integer', 'description' => 'The opportunity id.'],
                    ],
                    'required' => ['opportunity_id'],
                ],
            ],
        ];
    }
}
