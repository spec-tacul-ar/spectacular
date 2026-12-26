<x-layout.docs title="Users">
    <article class="prose">
        <h1>Users</h1>

        <p>A user describes a role in the software you’re building. Spectacular calls these roles <em>actors</em> in the MCP tools. To give someone access to the specification, <a href="/docs/team#invitations">invite them to the project</a>.</p>

        <p>In Restaurant Orders, <strong>Waiters</strong> take orders and <strong>Managers</strong> cancel them. Keeping those roles separate helps an agent spot an important question. Can a chef cancel an order too?</p>

        <p>A system can also play a role. For example, a payment provider might notify your application when a refund clears.</p>

        <x-docs.tip>If you find yourself adding too many users, you might want to think about creating a new user that encompasses others.</x-docs.tip>

        <h2 id="fields">Fields</h2>

        <h3>Name</h3>

        <p>Use a short, plural role name in title case.</p>
        
        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>Subscribers</x-docs.example>
                <x-docs.example>Anonymous Visitors</x-docs.example>
                <x-docs.example>Back Office Staff</x-docs.example>
                <x-docs.example>AI Agents</x-docs.example>
                <x-docs.example>API Clients</x-docs.example>
            </x-slot:good>

            <x-slot:bad>
                <x-docs.example>Anonymous visitors</x-docs.example>
                <x-docs.example>User</x-docs.example>
                <x-docs.example>People</x-docs.example>
                <x-docs.example>Registered users with more than two roles</x-docs.example>
                <x-docs.example>Sandra from accounts</x-docs.example>
            </x-slot:bad>
        </x-docs.examples>

        <h3>Summary</h3>

        <p>Summarise the duties of this user, how they interact with the system, and their motivations.</p>
        
        <x-docs.examples>
            <x-slot:good>
                <x-docs.example>An anonymous visitor is one who has not authenticated with the system. They will therefore not have access to the members-only area but can still access a limited number of resources.</x-docs.example>
            </x-slot:good>
        </x-docs.examples>

        <h2 id="deleting">Deleting</h2>
        <p>Users cannot be deleted until they have been detached from all requirements.</p>
    </article>

    <x-docs.next-link href="/docs/features">Features</x-docs.next-link>
</x-layout.docs>
