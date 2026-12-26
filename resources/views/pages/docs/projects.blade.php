<x-layout.docs title="Projects">
    <article class="prose">
        <h1>Projects</h1>

        <p>Keep one specification for the product your team maintains. A new chat, branch or release can reuse the same project. When an agent opens it, the project description should explain what the software does and where its responsibility ends.</p>

        <p>For example, the <a href="/docs/get-started">Restaurant Orders</a> project might begin with these two sentences.</p>

        <pre><code>Waiters send orders to the kitchen and chefs track what to cook next. The till handles payments and refunds separately.</code></pre>

        <p>Now an agent reviewing cancellations knows to check the kitchen queue and to ask before adding refund logic. Keep the exact cancellation rule on the <a href="/docs/requirements">requirement</a> so there’s only one place to update it.</p>

        <h2 id="fields">Fields</h2>

        <h3>Name</h3>

        <p>Use a name that will still make sense to you and your collaborators both now and in the future.</p>

        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>Acme Customer Portal</x-docs.example>
                <x-docs.example>Advent's Onboarding System</x-docs.example>
                <x-docs.example>Internal Support Dashboard</x-docs.example>
                <x-docs.example>Mobile App v2</x-docs.example>
            </x-slot:good>
            
            <x-slot:bad>
                <x-docs.example>New app</x-docs.example>
                <x-docs.example>Stuff to build</x-docs.example>
                <x-docs.example>MVP</x-docs.example>
                <x-docs.example>Client project</x-docs.example>
            </x-slot:bad>
        </x-docs.examples>

        <h3>Introduction</h3>

        <p>Explain why the product exists, what it covers and what you expect it to achieve.</p>

        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>This project defines the customer dashboard for self-service account management. It should reduce support requests by allowing account owners to manage billing, invoices, team access, and subscription changes without contacting support.</x-docs.example>
            </x-slot:good>
            
            <x-slot:bad>
                <x-docs.example>This project is for the dashboard.</x-docs.example>
            </x-slot:bad>
        </x-docs.examples>

        <p>This is a rich text field so feel free to add as much detail as you think might be needed. It's a good place to mention things that are not within scope.</p>

        <h2 id="organising">Organising</h2>

        <p>As your specification grows, you'll find better ways to arrange it. Click the <em>Organise</em> button in the navbar to reveal a sidebar that lists the project's users and features. Features can be further expanded to reveal their requirements. Requirements can also be reorganised and even dragged to other features.</p>

        <h2 id="exporting">Exporting</h2>

        <p>The <em>Export</em> button in the navbar reveals the options to download your project as HTML, Markdown and JSON. Collaborators can export private projects. Signed-in readers can also export published public projects.</p>

        <p>For AI-assisted development, prefer connecting your agent through the <a href="/docs/ai#connect-agents">MCP server</a>. Your agent can <a href="/docs/get-started#existing-codebase">create a specification from your code</a>, save decisions as you make them and check what changed since its last read.</p>

        <p>If your agent does not support MCP, you can still copy the Markdown export link and provide it directly.</p>

        <h2 id="publishing">Publishing a specification</h2>

        <p>Use <a href="/docs/sharing">public sharing</a> to publish a live, read-only specification that anyone can visit and signed-in readers can follow. For private access, <a href="/docs/team">invite collaborators</a>.</p>

        <h2 id="filtering">Filtering</h2>

        <p>When specifications get large, it's helpful to be able to drill down to the requirements you need for the day. Clicking the filter button in the navbar will reveal a sidebar with a number of filter options.</p>

        <p>In addition to hiding certain features, you can create combinations of requirement status and user fields. Each section can be reset with a button press.</p>

        <x-docs.tip>If you find you're suddenly missing a lot of requirements, you've probably left a filter on.</x-docs.tip>

        <h2 id="archiving">Archiving</h2>

        <p>Owners can archive a project from the edit side panel. Archived projects are moved into their own section on the projects page so you can concentrate on active projects.</p>

        <p>Archived projects are read-only. Collaborators can still view the specification and exports, but editing controls are hidden until the project is restored.</p>

        <p>Owners can restore an archived project from the projects page or from the archived notice at the top of the project. Restoring a project moves it back into the active project list and makes editing available again.</p>

        <h2 id="deleting">Deleting</h2>

        <p>A project can be deleted from the edit side panel. Archived projects can also be deleted from the notice at the top of the project. Beware that this is an irreversible action: Spectacular does not keep copies of your projects once deleted. Be sure to export your data if there is a possibility that you might want to recover it.</p>
    </article>

    <x-docs.next-link href="/docs/users">Users</x-docs.next-link>
</x-layout.docs>
