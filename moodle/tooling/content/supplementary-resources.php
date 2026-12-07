<?php
/** Reviewed introductory material; no assessment tasks or release-date changes. */
return [
    'sectionintro' => '<p>Optional background reading to help you understand the course vocabulary and prepare questions. Start with the area you want to review; these notes are not graded assignments.</p><p>For weekly preparation and your assigned group task, follow <a href="/mod/page/view.php?id=44">Course Home and Weekly Workflow</a> and the worksheets in your numbered topic and subtopic. Lecture slides are in Session Handouts and videos are in Recordings. Worksheet release dates still apply.</p>',
    'pages' => [
        45 => [
            'name' => 'Blockchain foundations — introductory notes',
            'intro' => '<p>A short introduction to shared ledgers, transactions and consensus. Supports Topics 1, 2, 4 and 5.</p>',
            'content' => <<<'HTML'
<h3>What a blockchain records</h3>
<p>A blockchain is a shared record maintained by a network. Transactions describe proposed changes, such as a payment. Blocks collect transactions and link to earlier blocks using cryptographic hashes. Network participants check the rules rather than relying on one organisation to maintain the only copy.</p>
<h3>Four ideas to distinguish</h3>
<ul>
<li><strong>Hash:</strong> a compact fingerprint of data, useful for detecting changes. It is not encryption that can be reversed with a key.</li>
<li><strong>Digital signature:</strong> evidence that a transaction was authorised by a particular key. It does not reveal the private key.</li>
<li><strong>Validation:</strong> checking whether a transaction or block follows the protocol rules.</li>
<li><strong>Consensus:</strong> the process for agreeing which valid history the network follows when different proposals exist.</li>
</ul>
<p>Bitcoin uses proof of work: miners compete to propose blocks through computational work. Ethereum uses proof of stake: validators stake ETH and participate in proposing and confirming blocks. Ethereum moved away from mining in 2022.</p>
<p><strong>Keep the limits in mind:</strong> a valid signature does not establish a person's real-world identity. A ledger can make changes detectable without proving that information supplied to it was truthful.</p>
<h3>Optional self-check</h3>
<p>A signed payment is broadcast to a network. Explain why a valid signature alone does not settle whether the same funds have already been spent.</p>
<h3>Read more</h3>
<ul><li><a href="https://bitcoin.org/en/how-it-works">Bitcoin.org: how Bitcoin works</a> — ledgers, signatures and mining.</li><li><a href="https://ethereum.org/developers/docs/consensus-mechanisms/pos/">Ethereum.org: proof of stake</a> — Ethereum's consensus model.</li></ul>
HTML,
        ],
        46 => [
            'name' => 'Wallets and transactions — introductory notes',
            'intro' => '<p>Understand addresses, keys and the steps between signing and confirmation. Supports Topics 2, 3, 4 and 6.</p>',
            'content' => <<<'HTML'
<h3>A wallet is an interface, not a bag of coins</h3>
<p>A wallet helps you inspect accounts and authorise actions. Assets are recorded on the network; controlling the relevant keys lets you authorise transactions. With a custodial service, another organisation controls those keys for you.</p>
<ul><li><strong>Address:</strong> identifies a destination or account. It can be shared to receive funds, but publishing it can reveal transaction history.</li><li><strong>Private key:</strong> authorises signatures. Never send it to another person or paste it into a website.</li><li><strong>Recovery phrase:</strong> in wallets that use one, a backup from which keys can be recovered. Treat it as secret, not as an ordinary account password.</li></ul>
<h3>From intent to confirmation</h3>
<ol><li>Prepare an action: choose the network, destination, amount and any contract interaction.</li><li>Review the request in the wallet, including fees and permissions, before signing.</li><li>The signed transaction is broadcast. Pending does not mean included or successful.</li><li>A block includes the transaction; inspect its execution status and confirmations in a block explorer.</li></ol>
<p>On Ethereum, a transaction can transfer ETH, deploy a contract or call an existing contract. Gas measures execution work. A reverted transaction can still incur a fee for work performed.</p>
<h3>Optional self-check — no funds required</h3>
<p>Using a public transaction already shown in a block explorer, identify its network, sender, destination, status and fee. You do not need to connect a wallet, sign anything or buy tokens.</p>
<h3>Read more</h3>
<ul><li><a href="https://ethereum.org/wallets/">Ethereum.org: wallets, accounts and keys</a>.</li><li><a href="https://ethereum.org/developers/docs/transactions/">Ethereum.org: transactions</a> — signed instructions and their lifecycle.</li></ul>
HTML,
        ],
        47 => [
            'name' => 'Smart contracts — introductory notes',
            'intro' => '<p>Learn how on-chain programs use state, functions and permissions. Supports Topics 6 and 7.</p>',
            'content' => <<<'HTML'
<h3>Code and state at an address</h3>
<p>On Ethereum, a smart contract is a program with code and stored data at an address. Its functions define the actions it supports; its state records information such as balances or permissions. A transaction can call a function, and the Ethereum Virtual Machine executes the relevant instructions.</p>
<h3>A simple example</h3>
<p>Imagine a digital vending machine with a stock count and a purchase function. The function checks payment and stock before updating the state. If a required condition fails, execution can revert. The analogy describes programmed rules, not a guarantee that every contract is safe.</p>
<h3>Questions to ask when reading a contract</h3>
<ul><li>Which functions can anyone call, and which require a privileged account?</li><li>What data changes when a function succeeds?</li><li>What conditions could make the operation fail?</li><li>Does the program depend on external data? An oracle supplies off-chain information; the contract does not independently establish whether that information is true.</li></ul>
<p>Distinguish reading data from submitting a state-changing transaction. Wallet approval is not proof of contract quality: review the requested action before signing.</p>
<h3>Optional self-check</h3>
<p>Describe the inputs, checks and state changes for a vending-machine purchase. What should happen if the machine has no stock?</p>
<h3>Read more</h3>
<p><a href="https://ethereum.org/developers/docs/smart-contracts/">Ethereum.org: introduction to smart contracts</a> — functions, state, composability and oracles. Read the explanation first; deploying code is not required for these notes.</p>
HTML,
        ],
        48 => [
            'name' => 'Applications and protocols — introductory notes',
            'intro' => '<p>Separate the application interface from the infrastructure and rules behind it. Supports Topics 6, 7, 8 and 9.</p>',
            'content' => <<<'HTML'
<h3>The application is more than its website</h3>
<p>A decentralised application typically combines a user interface with smart contracts. The interface displays information and prepares requests; the contracts implement on-chain rules. Different interfaces can interact with the same contracts.</p>
<h3>Follow the layers</h3>
<ul><li><strong>Interface:</strong> the website or app you use. Its availability and accuracy are separate from the underlying blockchain.</li><li><strong>Wallet:</strong> helps you inspect and authorise a request.</li><li><strong>Network connection:</strong> software communicates with a blockchain node to read data and submit transactions.</li><li><strong>Contracts and protocol:</strong> define the on-chain operations and how components interact.</li></ul>
<p>Some applications depend on centralised websites or services even when their contracts run on a decentralised network. Ask which parts can fail independently and which organisations or privileged accounts remain trusted.</p>
<h3>Separate access from safety</h3>
<p>Being able to open an application or connect a wallet does not establish that its contracts, permissions or economic design are safe. Learn how the system works before considering any interaction involving assets.</p>
<h3>Optional self-check — observation only</h3>
<p>Choose an application discussed in a lecture and sketch its interface, wallet, network connection and contracts. Mark any dependencies you cannot yet explain. Do not connect a wallet or deposit funds for this exercise.</p>
<h3>Read more</h3>
<p><a href="https://ethereum.org/developers/docs/dapps/">Ethereum.org: technical introduction to decentralised applications</a> — architecture, benefits and limitations. Use this for concepts, not as a recommendation to use a particular service.</p>
HTML,
        ],
        49 => [
            'name' => 'Security and responsible participation',
            'intro' => '<p>Practical safety habits and respectful collaboration throughout the cohort.</p>',
            'content' => <<<'HTML'
<h3>Protect keys and check requests</h3>
<ul><li>Never share private keys or recovery phrases, including in screenshots, submissions, chats or screen shares.</li><li>Check the exact website address. Unexpected support messages, urgent requests and giveaways are common phishing patterns.</li><li>Before signing, check the network, destination, amount and permissions. Stop if you cannot explain what a request authorises.</li><li>Token spending approvals can grant ongoing permissions. Review the spender and limit rather than approving blindly.</li></ul>
<p>A familiar logo or a message claiming to be from support is not proof of identity. Verify unexpected requests through a communication channel you already trust. Never disclose a password, private key or recovery phrase to someone offering help.</p>
<h3>Learn without putting assets at risk</h3>
<p>These introductory notes require no purchase, deposit or wallet connection. Use public examples for observation. If a later exercise involves a wallet, follow the published exercise instructions and ask your mentor before proceeding when something is unclear.</p>
<h3>Work responsibly with the cohort</h3>
<p>Use the cohort WhatsApp community for coordination and questions, and Moodle for course materials and assignments. Credit sources in presentations, distinguish evidence from opinion, and remove personal information from screenshots. Ask for consent before recording or sharing another participant's contribution.</p>
<h3>Optional self-check</h3>
<p>Someone offers to fix a wallet problem if you send your recovery phrase. Identify the warning sign and explain how you would verify the request without revealing secrets.</p>
<h3>Read more</h3>
<p><a href="https://ethereum.org/security/">Ethereum.org: security and scam prevention</a> — recovery phrases, phishing and transaction permissions.</p>
HTML,
        ],
    ],
    'reference' => [
        'name' => 'Ethereum.org — learning hub',
        'intro' => '<p>Optional further reading from Ethereum.org on wallets, smart contracts, network fees and applications. Begin with the explanations linked from the introductory notes above, then explore topics that interest you. This is an external reference, not a course assignment or a requirement to buy tokens or connect a wallet.</p>',
        'externalurl' => 'https://ethereum.org/learn/',
    ],
];
