<x-layout.docs title="Connect an agent">
    <article class="prose">
        <h1 id="connect-agents">Connect an agent</h1>

        <p><a href="https://spec.tacul.ar/app/register">Create an account</a> on Spectacular Cloud or sign in to your <a href="/docs/self-hosting">self-hosted installation</a>. You can create your first project from the connected agent.</p>

        <p>Follow the setup guide for <a href="/docs/mcp/claude">Claude Code</a>, <a href="/docs/mcp/codex">Codex</a> or <a href="/docs/mcp/cursor">Cursor</a>. Spectacular uses the Model Context Protocol (MCP) so your agent can read the current specification and, with permission, edit it.</p>

        <h3 id="server-url">Server URL</h3>

        <p>For Spectacular Cloud, use the following remote HTTP endpoint. For a self-hosted installation, replace the domain with your own.</p>

        <pre><code>https://spec.tacul.ar/mcp/specifications</code></pre>

        <h2 id="authentication">Authentication</h2>

        <p>Most agents will attempt authentication using a standard OAuth flow like those of social logins. Simply follow the browser sign-in flow when your client asks you to authenticate.</p>

        <p>If your client does not support OAuth for remote MCP servers, simple bearer tokens are available in your account's <a href="/app/account/integrations">integrations</a> section. Pass the token as a bearer token in the HTTP authorization header:</p>

        <pre><code>Authorization: Bearer YOUR_SPECTACULAR_TOKEN</code></pre>

        <p>To check the connection, ask your agent to list your Spectacular projects. An empty list is fine for a new account. You can now <a href="/docs/get-started">create a specification</a> or <a href="/docs/use-cases#demo">try the demo</a>.</p>

        <h2 id="changes">Keep a session up to date</h2>

        <p>If you’re building an MCP client, keep a separate copy of each specification and its checkpoint.</p>

        <ol>
            <li>Read <code>project-get</code> and save its <code>generated_at</code> timestamp.</li>
            <li>Pass that value as <code>since</code> to <code>project-get-changes</code>. Merge changed fields, add new items and remove deleted items along with their descendants.</li>
            <li>After applying the response, save its <code>generated_at</code> even if nothing changed. Check the parent requirement again before acting on a changed criterion.</li>
        </ol>

        <p>Without a saved copy, with a checkpoint older than <code>history_starts_at</code>, or without access to history, read the full specification again. Only collaborators can request changes and history.</p>

        <h2 id="available-tools">MCP tool reference</h2>

        <p>The Spectacular MCP server lets agents inspect, author and organise specifications, track criterion progress, resolve unknowns and update requirement verification. Writing requires owner or editor access to an active project.</p>

        <p>If your client groups tools, use <code>search_tools</code> to find individual entity operations and <code>execute_tools</code> to call them. You can request the project list, full specification and changes directly.</p>

        <table>
            <thead>
                <tr>
                    <th>Tool</th>
                    <th>What it does</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><code>project-list</code></td>
                    <td>Lists the specifications available to the authenticated account.</td>
                </tr>
                <tr>
                    <td><code>project-get</code></td>
                    <td>Returns a full specification, including users, features, requirements, criteria, blockers, and unknowns.</td>
                </tr>
                <tr>
                    <td><code>project-get-details</code></td>
                    <td>Returns focused project context and metadata. Can include project revisions since a timestamp; use project-get for the complete specification.</td>
                </tr>
                <tr>
                    <td><code>actor-get</code><br><code>feature-get</code><br><code>requirement-get</code><br><code>criterion-get</code><br><code>assignment-get</code><br><code>unknown-get</code></td>
                    <td>Returns one entity of the named type. Each can include its revisions since a timestamp. These focused reads return description fields as stored HTML; write tools accept HTML.</td>
                </tr>
                <tr>
                    <td><code>project-get-changes</code></td>
                    <td>Returns project entities that changed since an ISO 8601 timestamp. Clients must discard cached descendants when their parent is deleted; individual child deletion records may be omitted.</td>
                </tr>
                <tr>
                    <td><code>project-find-public</code></td>
                    <td>Finds a published specification by its public slug.</td>
                </tr>
                <tr>
                    <td><code>project-list-accounts</code></td>
                    <td>Matches revision authors to accounts when explaining who changed a rule.</td>
                </tr>
                <tr>
                    <td><code>project-get-history</code><br><code>actor-get-history</code><br><code>feature-get-history</code><br><code>requirement-get-history</code><br><code>criterion-get-history</code><br><code>assignment-get-history</code><br><code>unknown-get-history</code></td>
                    <td>Reads revisions for a project or specification item. Historical revisions are read-only through MCP.</td>
                </tr>
                <tr>
                    <td><code>project-create</code><br><code>project-edit</code></td>
                    <td>Creates or edits the specification’s product context, name and language. The creator becomes its owner. Project deletion is unavailable.</td>
                </tr>
                <tr>
                    <td><code>actor-create</code><br><code>actor-edit</code><br><code>actor-delete</code><br><code>actor-reorder</code></td>
                    <td>Manages product user roles and their display order. Deleting a role also soft-deletes its requirement assignments.</td>
                </tr>
                <tr>
                    <td><code>feature-create</code><br><code>feature-edit</code><br><code>feature-delete</code><br><code>feature-reorder</code></td>
                    <td>Manages capability groups and their display order. Removing a feature soft-deletes its specification descendants and retains revisions.</td>
                </tr>
                <tr>
                    <td><code>requirement-create</code><br><code>requirement-edit</code><br><code>requirement-delete</code><br><code>requirement-reorder</code></td>
                    <td>Manages user stories, moves them between features in the same specification and sets their display order. References are generated by the server and retained.</td>
                </tr>
                <tr>
                    <td><code>criterion-create</code><br><code>criterion-edit</code><br><code>criterion-delete</code><br><code>criterion-move</code><br><code>criterion-reorder</code></td>
                    <td>Manages acceptance conditions, criterion readiness and display order. Criteria can move between requirements in the same specification.</td>
                </tr>
                <tr>
                    <td><code>unknown-create</code><br><code>unknown-edit</code><br><code>unknown-delete</code><br><code>unknown-move</code></td>
                    <td>Manages unresolved product questions. Use unknown-resolve to record an established answer before removing a question.</td>
                </tr>
                <tr>
                    <td><code>assignment-create</code><br><code>assignment-delete</code></td>
                    <td>Attaches or detaches product user roles from a requirement to generate its title. These are not assignments to project collaborators.</td>
                </tr>
                <tr>
                    <td><code>unknown-resolve</code></td>
                    <td>Appends an established clarification to the requirement description and removes the unknown in one operation.</td>
                </tr>
                <tr>
                    <td><code>requirement-set-verification</code></td>
                    <td>Marks a requirement verified or unverified. Blocked requirements cannot be verified.</td>
                </tr>
            </tbody>
        </table>

        <p>Focused read and write tools are separated by entity type, with no generic <code>type</code> selector. Each write tool accepts only that entity’s fields. Creation and organisation use explicit parent IDs: <code>project_id</code> for users and features, <code>feature_id</code> for requirements, and <code>requirement_id</code> for criteria, unknowns and assignments.</p>

        <h2 id="writing-specifications">Writing specifications</h2>

        <p>Ask your agent to read the current specification before changing it. Start with the project purpose and scope. Use plural role names in title case, such as <em>Restaurant Managers</em> and <em>Waiters</em>. Group capabilities into features such as <em>Orders</em>, then write small requirements with clear acceptance criteria. Criteria describe observable acceptance conditions; unknowns record unanswered product questions.</p>

        <p>Requirement names contain only the action, such as <em>take orders</em>. Attach the <em>Waiters</em> role through an assignment to produce the title <em>Waiters can take orders</em>. Assignments refer to product users, not project collaborators.</p>

        <p>Provide description fields and clarifications as HTML for storage and rich text display. Clarifications supplied when resolving unknowns are appended to the existing description. User summaries are plain text. Editing an item changes only the supplied fields; omitted fields and child items remain in place. Supplying a description replaces its current content, so include any existing content you want to retain. Use the separate tools to add or remove criteria, unknowns and assignments. To clear a nullable field, supply <code>null</code>.</p>

        <p>Agents may author and revise draft requirements when you ask them to write a specification. They must leave drafts out of implementation and verification. Full specification and requirement reads include a state of <code>draft</code>, <code>blocked</code>, <code>open</code>, <code>implemented</code> or <code>verified</code>. Draft and blocked take display precedence. Implemented means at least one criterion exists and all criteria are met. Changes omit the derived state, so fetch the requirement again when you need its current state.</p>

        <p>Verification means a human has checked the work and believes it is ready. An agent can record your sign-off when you explicitly ask it to and all existing criteria are met. Passing tests or marking the criteria ready alone does not verify the requirement. Changes to the requirement or its child items clear verification.</p>

        <p>Each changed save appends a revision attributed to the authenticated account and marked as an AI change. Removals are soft deletions; prior revisions are retained. Account settings, participants, timestamps, permanent references and historical revisions are outside the write interface. Projects cannot be deleted, and there are no purge, restore or rollback operations through MCP.</p>

        <p>When broadcasting is enabled, connected project views receive live updates when specification items are added, changed, moved, reordered or removed.</p>

        <h2>Related prompts</h2>

        <ul>
            <li><a href="/docs/use-cases#workflow" id="workflow">Implement a requirement and check the result</a></li>
            <li><a href="/docs/use-cases#prototyping" id="prototyping">Explore a change in scope</a></li>
            <li><a href="/docs/use-cases#example-prompts" id="example-prompts">Turn meeting notes into requirements</a></li>
        </ul>
    </article>

    <x-docs.next-link href="/docs/projects">Projects</x-docs.next-link>
</x-layout.docs>
