<x-layout.docs title="Requirements">
    <article class="prose">
        <h1>Requirements</h1>

        <p>Write one behaviour that a person can accept or reject. <em>Managers can cancel orders</em> is small enough to demonstrate. Describe what happens when a manager confirms or dismisses the prompt in the <a href="#criteria">acceptance criteria</a>.</p>

        <p>Try reading the story to someone who has never seen the ticket. If they have to guess what happens in a particular case, add an <a href="#unknowns">unknown</a>. Once you have the answer, capture the outcome in a <a href="#criteria">criterion</a>.</p>

        <h2 id="fields">Fields</h2>

        <h3>Title</h3>
        
        <p>This succinctly describes what can be achieved thanks to this requirement. Some like to add the motivation to the end of the user story name, but we recommend adding this to the description.</p>
        
        <p>You can specify which types of users are able to utilise the functionality defined in this requirement.</p>
        
        <p>For instance, you may want to make it clear that only administrators are allowed to ban users.</p>

        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>Anonymous Visitors can see the latest news items on the homepage.</x-docs.example>
                <x-docs.example>Staff can submit new sales reports.</x-docs.example>
                <x-docs.example>Managers can compile a roster of volunteers.</x-docs.example>
            </x-slot:good>

            <x-slot:bad>
                <x-docs.example>Users can news.</x-docs.example>
                <x-docs.example>Staff can submit new sales reports on the last Friday of the month if requested by management. This can be achieved through the dashboard.</x-docs.example>
                <x-docs.example>Supervisors, Administrators, Agents, Team Coordinators and Team Leads can compile a roster of volunteers.</x-docs.example>
            </x-slot:bad>
        </x-docs.examples>

        <h3>Description</h3>

        <p>Use this field to give more detail about this requirement and its acceptance criteria. It's a rich text field, so you can make it as detailed as needed.</p>

        <p>Try to include:</p>
        <ul>
            <li>Motivation for why the user might need this ability.</li>
            <li>Extra details about how the user interacts with this part of the system.</li>
            <li>Functionality you wish to exclude from the requirement. For instance, you might want to make it clear that the user login requirement does not include a <em>remember me</em> function.</li>
        </ul>

        {{-- TODO Much more advice here. --}}

        <h3>Source</h3>

        <p>Use this field to note where the requirement has come from. This is particularly useful when someone queries how something got into the specification. Be sure to keep adding to it as more information comes in.</p>

        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>Project kickoff meeting</x-docs.example>
                <x-docs.example>Email from Jane, 14th Jan 2022</x-docs.example>
                <x-docs.example>Focus group notes ({{ now()->subMonths(2)->format('F Y') }})</x-docs.example>
            </x-slot:good>

            <x-slot:bad>
                <x-docs.example>Meeting</x-docs.example>
                <x-docs.example>Sandra's email</x-docs.example>
            </x-slot:bad>
        </x-docs.examples>

        <h3>Blocked</h3>

        <p>Check this if something is holding up the completion of the requirement and give a reason why.</p>

        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>API keys provided by client do not work.</x-docs.example>
                <x-docs.example>Need legacy export format before proceeding.</x-docs.example>
                <x-docs.example>Need further clarification on questions below.</x-docs.example>
            </x-slot:good>

            <x-slot:bad>
                <x-docs.example>Not working</x-docs.example>
            </x-slot:bad>
        </x-docs.examples>

        <h3 id="verification">Verification</h3>

        <p><strong>Verified</strong> means a human has checked the work and believes it is ready.</p>

        <p>Choose <strong>Mark verified</strong> in the requirement's dropdown menu to record your sign-off. Choose <strong>Mark unverified</strong> to withdraw that sign-off. Blocked requirements cannot be verified. The menu hides verification for drafts, but verifying a draft through the API clears its draft status.</p>

        <p>If a requirement has acceptance criteria, mark them all Ready before verifying it. Marking the last criterion Ready makes the requirement Implemented. A requirement without criteria stays Open until you verify it.</p>

        <p>Changing the requirement, its criteria, unknowns or actor assignments clears verification. Draft and Blocked take precedence over Implemented when displaying its state.</p>

        <h3 id="criteria">Acceptance Criteria</h3>

        <p>Acceptance criteria describe observable outcomes that show whether a requirement has been satisfied. They are optional and can be reordered or removed when editing a requirement.</p>

        <h4>Name</h4>

        <p>Describe a specific outcome that can be verified.</p>

        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>Customers can see the ingredients for each menu item.</x-docs.example>
                <x-docs.example>Unavailable dishes are marked and their missing ingredients are highlighted.</x-docs.example>
            </x-slot:good>

            <x-slot:bad>
                <x-docs.example>Make this work</x-docs.example>
                <x-docs.example>Fix this</x-docs.example>
            </x-slot:bad>
        </x-docs.examples>

        <h4>Is ready</h4>

        <p>Check this box when the acceptance condition is met. A green tick and the label Ready appear beside the criterion. You can also choose Mark ready or Mark not ready from its dropdown menu.</p>

        <h3 id="unknowns">Unknowns</h3>

        <p>This is a very powerful feature that lets you note talking points directly on the specification. Unlike blockers, Unknowns are for documenting ambiguities that should be resolved before the work can even commence.</p>

        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>How long should it wait until a reminder notification is sent?</x-docs.example>
                <x-docs.example>What happens if the user is not authenticated for this action?</x-docs.example>
                <x-docs.example>Is there a limit to the number of seats a customer can reserve?</x-docs.example>
            </x-slot:good>

            <x-slot:bad>
                <x-docs.example>This doesn't make sense.</x-docs.example>
                <x-docs.example>We can't start until we have the legacy DB connection details.</x-docs.example>
            </x-slot:bad>
        </x-docs.examples>

        <h4 id="resolving-unknowns">Resolving unknowns</h4>

        <p>Each unknown can be quickly marked as resolved using its dropdown menu. This will show a modal where you can append the clarification to the requirement description.</p>

        <h4 id="drafts">Draft requirements</h4>

        <p>Mark a requirement as draft when it needs more detail or belongs to a later phase. Verified requirements cannot be marked as draft. Requirements can be both draft and blocked. Drafts are excluded from the project verification percentage, which includes all non-draft requirements regardless of their acceptance criteria.</p>

        <p>Ask your agent to <a href="/docs/get-started#decision">refine a draft</a> as you answer questions. Clear the draft flag when you agree on the wording. Until then, agents should leave the requirement and its criteria out of planning, implementation and verification.</p>

        <h2 id="cloning">Clone a requirement</h2>

        <p>Choose <strong>Clone</strong> from a requirement’s menu to start a new story with the same roles, description, source, criteria and unknowns. Select the destination feature and change the title before saving. The new story gets its own reference.</p>

        <p>Review the copied draft and blocker settings. The form also copies checked criteria, so clear any readiness marks that the new story still needs to earn. Verification belongs to the original requirement.</p>

        <h2 id="deleting">Deleting requirements</h2>

        <p>Requirements can be deleted using the item in the requirement's dropdown menu.</p>
    </article>

    <x-docs.next-link href="/docs/team">Team</x-docs.next-link>
</x-layout.docs>
