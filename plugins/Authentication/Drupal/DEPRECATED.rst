Drupal authentication plugin: deprecated
========================================

The Drupal authentication plugin is deprecated and will be removed in a
future release. The supported ways to sign in are the LDAP, ActiveDirectory,
SAML and Shibboleth plugins and the OAuth2 login.

What the plugin does
--------------------

It checks user names and passwords against a Drupal database.

What to use instead
-------------------

Let Drupal act as an OpenID Connect or SAML identity provider (for example
with the simple_oauth or a SAML IdP module) and connect it with the OAuth2
login or the SAML plugin, or connect both Drupal and LibreBooking to the
same LDAP directory.

See the authentication chapters of the documentation:
https://librebooking.readthedocs.io/

While the plugin is still shipped, LibreBooking writes an error to the log
on each request that loads it.

If you depend on this plugin and none of the alternatives works for you,
please open an issue at https://github.com/LibreBooking/librebooking/issues
and describe your setup.
