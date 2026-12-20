# PARTIALRETURNS FOR [DOLIBARR ERP & CRM](https://www.dolibarr.org)

## Features

Description of the module...

<!--
![Screenshot partialreturns](img/screenshot_partialreturns.png?raw=true "Partialreturns"){imgmd}
-->

Other external modules are available on [Dolistore.com](https://www.dolistore.com).

## Translations

Translations can be completed manually by editing files in the module directories under `langs`.

<!--
This module contains also a sample configuration for Transifex, under the hidden directory [.tx](.tx), so it is possible to manage translation using this service.

For more information, see the [translator's documentation](https://wiki.dolibarr.org/index.php/Translator_documentation).

There is a [Transifex project](https://transifex.com/projects/p/dolibarr-module-template) for this module.
-->


## Installation

Prerequisites: You must have Dolibarr ERP & CRM software installed. You can download it from [Dolistore.org](https://www.dolibarr.org).
You can also get a ready-to-use instance in the cloud from https://saas.dolibarr.org


### From the ZIP file and GUI interface

If the module is a ready-to-deploy zip file, so with a name `module_xxx-version.zip` (e.g., when downloading it from a marketplace like [Dolistore](https://www.dolistore.com)),
go to menu `Home> Setup> Modules> Deploy external module` and upload the zip file.

Note: If this screen tells you that there is no "custom" directory, check that your setup is correct:

<!--

- In your Dolibarr installation directory, edit the `htdocs/conf/conf.php` file and check that following lines are not commented:

    ```php
    //$dolibarr_main_url_root_alt ...
    //$dolibarr_main_document_root_alt ...
    ```

- Uncomment them if necessary (delete the leading `//`) and assign the proper value according to your Dolibarr installation

    For example :

    - UNIX:
        ```php
        $dolibarr_main_url_root_alt = '/custom';
        $dolibarr_main_document_root_alt = '/var/www/Dolibarr/htdocs/custom';
        ```

    - Windows:
        ```php
        $dolibarr_main_url_root_alt = '/custom';
        $dolibarr_main_document_root_alt = 'C:/My Web Sites/Dolibarr/htdocs/custom';
        ```
-->

<!--

### From a GIT repository

Clone the repository in `$dolibarr_main_document_root_alt/partialreturns`

```shell
cd ....../custom
git clone git@github.com:gitlogin/partialreturns.git partialreturns
```

-->

### Core changes
If changes in Dolibarr core are needed in your version of Dolibarr, you must either:
- Merge the contents of the htdocs folder into corechange-__DOL_VERSION__ with the root of your Dolibarr folder.
- If your Dolibarr is a git folder, it is better to apply the patch in the root of the module folder from the Dolibarr root folder with the command:

    git apply custom/partialreturns/patch_file.diff
### Final steps

Using your browser:

  - Log into Dolibarr as a super-administrator
  - Go to "Setup"> "Modules"
  - You should now be able to find and enable the module



## Licenses

### Main code

GPLv3 or (at your option) any later version. See file COPYING for more information.

### Documentation

All texts and readme's are licensed under [GFDL](https://www.gnu.org/licenses/fdl-1.3.en.html).

PartialReturns Module for Dolibarr
General Description:
The PartialReturns module is an extension dedicated to Dolibarr, specifically designed to allow partial returns in TakePOS module. It provides a practical and intuitive solution that allows users to:

Create credit notes with customizable quantities: Users can select specific items and adjust the returned quantities according to their needs, simplifying the management of customer returns.
Manage refunds: The module includes a feature for generating refunds related to returns, providing better traceability and transparency in the process.
Key Features:

Partial returns with adjustable quantities:
Select items and define the quantities to be returned.
Automatically generate credit notes tailored to the chosen quantities.
Integration with TakePOS:
Simplifies return management directly from the TakePOS user interface.
Enables a fast and optimized workflow for point-of-sale operations.
Refund management:
Create and track refunds related to credit notes.
Improved traceability through links between credit notes and refund operations.
Ergonomics and simplicity:
Intuitive user interface integrated into Dolibarr.
Compatible with multi-entity features if enabled.
Use Cases:

Retail businesses using TakePOS that want to manage returns and refunds efficiently.
Complex return management where quantity adjustments are needed without returning an entire order.
Benefits:

Time savings: Streamlined process for handling returns and refunds.
Flexibility: Allows customized handling of returns according to customer needs.
Enhanced customer service: Quick and tailored responses for each return or refund situation.
This module enhances Dolibarr’s capabilities for retailers and boosts the efficiency of their operational management.
